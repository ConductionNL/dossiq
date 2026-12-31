<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Listener
 * @package   OCA\Dossiq\Listener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Service\Contract\ContractDecisionRequester;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes decidiq's outcome on a contract's renewal or termination back onto the contract.
 *
 * The contract waits under "Decision needed" (renewal-decision / termination-decision) from the
 * moment it asked. When decidiq concludes that decision: an approved renewal puts the contract back
 * in force, an approved termination lets it run out (`ending`), and a rejected or withdrawn one puts
 * it back where it stood (in force). The outcome is kept on the contract.
 *
 * Only the decision the contract itself is waiting on counts: the contract's `decisionRef` must be
 * the concluded decision and its status the one that decision put it in, so a stale or unrelated
 * event changes nothing. The write is the system's, as decidiq's conclusion is not the user's
 * edit, and it never throws into decidiq's dispatch.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */
class ContractDecisionOutcomeListener implements IEventListener {

	/**
	 * The status each kind of decision waits in, by decision type.
	 *
	 * @var array<string, string>
	 */
	private const WAITING = [
		'contract-renewal' => 'renewal-decision',
		'contract-termination' => 'termination-decision',
	];

	/**
	 * The status an approved decision leaves the contract in, by decision type.
	 *
	 * @var array<string, string>
	 */
	private const APPROVED = [
		'contract-renewal' => 'active',
		'contract-termination' => 'ending',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings OpenRegister and the register configuration.
	 * @param LoggerInterface $logger   The logger.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle decidiq's DecisionConcludedEvent.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
	 */
	#[Override]
	public function handle(Event $event): void {
		try {
			$this->project(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq ContractDecisionOutcomeListener: the outcome could not be written onto the contract',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * The outcome onto the contract, when the event concludes the decision a contract waits on.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	private function project(Event $event): void {
		$facts = $this->waitingFacts(event: $event);
		if ($facts === null) {
			return;
		}

		$this->saveOutcome(facts: $facts);
	}//end project()

	/**
	 * What a concluded contract decision says, or null when the event is not one a contract waits for.
	 *
	 * @param Event $event The event.
	 *
	 * @return array<string, string>|null The decision type, its status, the status the contract moves to, and the contract and decision ids.
	 */
	private function concludedFacts(Event $event): ?array {
		if ($this->read(event: $event, getter: 'getSubjectSchema') !== ContractDecisionRequester::SCHEMA) {
			return null;
		}

		$type = $this->read(event: $event, getter: 'getDecisionType');
		$status = strtolower($this->read(event: $event, getter: 'getStatus'));
		$next = $this->nextStatus(type: $type, status: $status);
		$contractId = $this->read(event: $event, getter: 'getSubjectId');
		$decisionId = $this->read(event: $event, getter: 'getDecisionId');
		if ($next === null || in_array('', [$contractId, $decisionId], true) === true) {
			return null;
		}

		return ['type' => $type, 'status' => $status, 'next' => $next, 'contractId' => $contractId, 'decisionId' => $decisionId];
	}//end concludedFacts()

	/**
	 * What a concluded decision says, with the object service, the register and the contract that waits for it.
	 *
	 * @param Event $event The event.
	 *
	 * @return array<string, mixed>|null The facts, null when the event is not one a contract waits for.
	 */
	private function waitingFacts(Event $event): ?array {
		$facts = $this->concludedFacts(event: $event);
		if ($facts === null) {
			return null;
		}

		$store = $this->store();
		if ($store === null) {
			return null;
		}

		return $this->withWaitingContract(facts: ($facts + ['objectService' => $store[0], 'register' => $store[1]]));
	}//end waitingFacts()

	/**
	 * The facts with the contract, when it still waits for this very decision.
	 *
	 * @param array<string, mixed> $facts What the decision says, with the object service and the register.
	 *
	 * @return array<string, mixed>|null The facts with `contract`, null when it moved on or waits for another decision.
	 */
	private function withWaitingContract(array $facts): ?array {
		$contract = $this->toArray(
			value: $facts['objectService']->find(
				$facts['contractId'],
				new ObjectFindOptions(register: $facts['register'], schema: ContractDecisionRequester::SCHEMA),
				_rbac: false,
				_multitenancy: false
			)
		);
		if ((string)($contract['decisionRef'] ?? '') !== $facts['decisionId'] || (string)($contract['status'] ?? '') !== self::WAITING[$facts['type']]) {
			return null;
		}

		return ($facts + ['contract' => $contract]);
	}//end withWaitingContract()

	/**
	 * Write the outcome of the decision onto its contract.
	 *
	 * @param array<string, mixed> $facts What the decision says, with the object service, the register and the contract as it is stored.
	 *
	 * @return void
	 */
	private function saveOutcome(array $facts): void {
		$contract = $facts['contract'];
		unset($contract['@self'], $contract['id']);
		$contract['status'] = $facts['next'];
		$contract['decisionOutcome'] = $facts['status'];
		$facts['objectService']->saveObject(
			object: $contract,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $facts['register'], schema: ContractDecisionRequester::SCHEMA),
				uuid: $facts['contractId']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveOutcome()

	/**
	 * The object service and the register, or null when either is unavailable.
	 *
	 * @return array{0: object, 1: string}|null The object service and the register.
	 */
	private function store(): ?array {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return null;
		}

		return [$objectService, $register];
	}//end store()

	/**
	 * The status a concluded decision leaves the contract in, or null when it is not one of a contract's or not concluded.
	 *
	 * @param string $type   The decision type.
	 * @param string $status decidiq's status.
	 *
	 * @return string|null The contract's next status.
	 */
	private function nextStatus(string $type, string $status): ?string {
		if (isset(self::WAITING[$type]) === false) {
			return null;
		}

		if ($status === 'approved') {
			return self::APPROVED[$type];
		}

		if ($status === 'rejected' || $status === 'withdrawn') {
			return 'active';
		}

		return null;
	}//end nextStatus()

	/**
	 * A string getter of the event, or '' when it has none.
	 *
	 * @param Event  $event  The event.
	 * @param string $getter The getter.
	 *
	 * @return string The value.
	 */
	private function read(Event $event, string $getter): string {
		if (method_exists($event, $getter) === false) {
			return '';
		}

		return trim((string)($event->{$getter}() ?? ''));
	}//end read()

	/**
	 * An OpenRegister answer as an array.
	 *
	 * @param mixed $value The answer.
	 *
	 * @return array<string, mixed> The array, or [] when it is not one.
	 */
	private function toArray(mixed $value): array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end toArray()
}//end class
