<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Contract
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Contract;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ContractDecisionDelegationInterface;
use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;
use Throwable;

/**
 * Asks decidiq to decide on renewing or terminating a contract, and marks the contract as waiting on it.
 *
 * A contract does not renew or end by an edit: the decision is decidiq's, which checks the mandate.
 * The request goes out first and the contract's status moves only when decidiq took it, so a refused
 * or unanswered request leaves the contract as it was. Nothing is approved here.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */
class ContractDecisionRequester {

	/**
	 * The schema of a contract.
	 *
	 * @var string
	 */
	public const SCHEMA = 'supplierContract';

	/**
	 * Each kind of request: the decision type decidiq gets and the status the contract waits in.
	 *
	 * @var array<string, array{decisionType: string, status: string}>
	 */
	public const KINDS = [
		'renewal' => ['decisionType' => ContractDecisionDelegationInterface::DECISION_TYPE_CONTRACT_RENEWAL, 'status' => 'renewal-decision'],
		'termination' => ['decisionType' => ContractDecisionDelegationInterface::DECISION_TYPE_CONTRACT_TERMINATION, 'status' => 'termination-decision'],
	];

	/**
	 * The statuses a contract can be asked about from: in force, or running out.
	 *
	 * @var array<int, string>
	 */
	private const ASKABLE = ['active', 'ending'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService                     $settings   OpenRegister and the register configuration.
	 * @param ContractDecisionDelegationInterface $delegation Raises the decision in decidiq.
	 * @param ObjectActionRight                   $right      Whether the caller may change the contract.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly ContractDecisionDelegationInterface $delegation,
		private readonly ObjectActionRight $right,
	) {
	}//end __construct()

	/**
	 * Ask decidiq for a renewal or termination decision on a contract.
	 *
	 * @param string $contractId The contract.
	 * @param string $kind       `renewal` or `termination`.
	 * @param string $userId     Who asks.
	 *
	 * @return array{contract: array<string, mixed>, decisionRef: string} The contract as stored and the decision.
	 *
	 * @throws RefusedException When the contract cannot be asked about, or decidiq did not take the request.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
	 */
	public function request(string $contractId, string $kind, string $userId): array {
		$plan = (self::KINDS[$kind] ?? null);
		if ($plan === null) {
			throw new RefusedException(
				rule: 'contract-decision-kind-unknown',
				sentence: 'Ask for a renewal or a termination.',
				status: RefusedException::STATUS_UNPROCESSABLE
			);
		}

		[$objectService, $register] = $this->store();
		$found = $this->findContract(objectService: $objectService, register: $register, contractId: $contractId);
		$contract = $this->toArray(value: $found);
		$this->assertAskable(found: $found, contract: $contract);

		$decisionRef = $this->raise(contract: $contract, contractId: $contractId, plan: $plan, userId: $userId);

		// The outcome of an earlier decision goes; this one is open.
		unset($contract['@self'], $contract['id'], $contract['decisionOutcome']);
		$contract['status'] = $plan['status'];
		$contract['decisionRef'] = $decisionRef;
		$saved = $this->saveContract(objectService: $objectService, target: [$register, $contractId], contract: $contract);

		return ['contract' => $saved, 'decisionRef' => $decisionRef];
	}//end request()

	/**
	 * Refuse a contract the caller may not change, or one that already waits or has ended.
	 *
	 * @param object               $found    The contract as OpenRegister returned it.
	 * @param array<string, mixed> $contract The contract's data.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the contract cannot be asked about.
	 */
	private function assertAskable(object $found, array $contract): void {
		if ($this->right->permits(object: $found, schema: self::SCHEMA, action: 'update') === false) {
			throw new RefusedException(
				rule: 'contract-decision-not-allowed',
				sentence: 'You may not change this contract.',
				status: RefusedException::STATUS_FORBIDDEN
			);
		}

		$status = (string)($contract['status'] ?? 'active');
		if (in_array($status, self::ASKABLE, true) === false) {
			throw new RefusedException(
				rule: 'contract-decision-pending',
				sentence: 'A decision on this contract has already been asked for.',
				status: RefusedException::STATUS_REFUSED
			);
		}
	}//end assertAskable()

	/**
	 * Raise the decision in decidiq: about the contract, on the procurement case when it has one.
	 *
	 * @param array<string, mixed>                       $contract   The contract.
	 * @param string                                     $contractId The contract id.
	 * @param array{decisionType: string, status: string} $plan       The kind of request.
	 * @param string                                     $userId     Who asks.
	 *
	 * @return string The decision id decidiq gave.
	 *
	 * @throws RefusedException When decidiq is not installed or did not take the request.
	 */
	private function raise(array $contract, string $contractId, array $plan, string $userId): string {
		try {
			return $this->delegation->raiseContractDecision(
				refs: [
					'caseRef' => trim((string)($contract['caseRef'] ?? '')),
					'contractRef' => $contractId,
					'decisionType' => $plan['decisionType'],
				],
				subject: self::subjectOf(contract: $contract, contractId: $contractId),
				mandateContext: ['requestedBy' => $userId, 'mandateScope' => 'contract']
			);
		} catch (RuntimeException $e) {
			throw self::unavailable(error: $e);
		}
	}//end raise()

	/**
	 * The contract as the subject of its decision.
	 *
	 * @param array<string, mixed> $contract   The contract.
	 * @param string               $contractId The contract id.
	 *
	 * @return array{subjectRegister: string, subjectSchema: string, subjectId: string, subjectLabel: string} The subject.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
	 */
	private static function subjectOf(array $contract, string $contractId): array {
		return [
			'subjectRegister' => 'dossiq',
			'subjectSchema' => self::SCHEMA,
			'subjectId' => $contractId,
			'subjectLabel' => trim((string)($contract['subject'] ?? $contract['number'] ?? $contractId)),
		];
	}//end subjectOf()

	/**
	 * The refusal when decidiq did not take the request.
	 *
	 * @param RuntimeException $error What decidiq answered.
	 *
	 * @return RefusedException The refusal.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
	 */
	private static function unavailable(RuntimeException $error): RefusedException {
		return new RefusedException(
			rule: 'contract-decision-unavailable',
			sentence: 'Decidiq did not take the request, so nothing changed. Is decidiq installed?',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $error
		);
	}//end unavailable()

	/**
	 * Read the contract as the caller.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register      The register.
	 * @param string $contractId    The contract.
	 *
	 * @return object The contract.
	 *
	 * @throws RefusedException When the caller cannot read it.
	 */
	private function findContract(object $objectService, string $register, string $contractId): object {
		try {
			$found = $objectService->find($contractId, new ObjectFindOptions(register: $register, schema: self::SCHEMA));
		} catch (Throwable) {
			$found = null;
		}

		if (is_object($found) === false || $this->toArray(value: $found) === []) {
			throw new RefusedException(
				rule: 'contract-not-found',
				sentence: 'This contract does not exist.',
				status: 404
			);
		}

		return $found;
	}//end findContract()

	/**
	 * Store the contract as the caller.
	 *
	 * @param object                     $objectService OpenRegister's object service.
	 * @param array{0: string, 1: string} $target        The register and the contract id.
	 * @param array<string, mixed>       $contract      The contract.
	 *
	 * @return array<string, mixed> The contract as stored.
	 *
	 * @throws RefusedException When OpenRegister refuses it.
	 */
	private function saveContract(object $objectService, array $target, array $contract): array {
		try {
			$saved = $objectService->saveObject(
				object: $contract,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $target[0], schema: self::SCHEMA),
					uuid: $target[1]
				)
			);
		} catch (Throwable $e) {
			throw new RefusedException(
				rule: 'contract-decision-not-recorded',
				sentence: 'Decidiq has the request, but the contract could not be marked as waiting on it.',
				status: RefusedException::STATUS_INDETERMINATE,
				previous: $e
			);
		}

		return $this->toArray(value: $saved);
	}//end saveContract()

	/**
	 * OpenRegister's object service and the register.
	 *
	 * @return array{0: object, 1: string} Service and register.
	 *
	 * @throws RefusedException When OpenRegister or the configuration is absent.
	 */
	private function store(): array {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		if ($objectService === null || $register === '') {
			throw new RefusedException(
				rule: 'register-unavailable',
				sentence: 'OpenRegister is not available.',
				status: RefusedException::STATUS_INDETERMINATE
			);
		}

		return [$objectService, $register];
	}//end store()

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
