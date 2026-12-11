<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use JsonSerializable;
use OCA\Decidiq\Event\DecisionConcludedEvent;
use OCA\Dossiq\Listener\ContractDecisionOutcomeListener;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * decidiq's outcome on a contract's renewal or termination comes back onto the contract (#6041).
 */
class ContractDecisionOutcomeListenerTest extends TestCase {

	/**
	 * The contract the register holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $contract = [];

	/**
	 * What was saved, or null when nothing was.
	 *
	 * @var array{object: array<string, mixed>, uuid: string|null, rbac: bool}|null
	 */
	private ?array $saved = null;

	/**
	 * Each outcome and the status it leaves the contract in.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function outcomes(): array {
		return [
			'renewal approved' => ['contract-renewal', 'renewal-decision', 'approved', 'active'],
			'renewal rejected' => ['contract-renewal', 'renewal-decision', 'rejected', 'active'],
			'termination approved' => ['contract-termination', 'termination-decision', 'approved', 'ending'],
			'termination withdrawn' => ['contract-termination', 'termination-decision', 'withdrawn', 'active'],
		];
	}//end outcomes()

	/**
	 * A concluded decision the contract waits on sets its status and keeps the outcome.
	 *
	 * @param string $type     The decision type.
	 * @param string $waiting  The status the contract waits in.
	 * @param string $status   decidiq's status.
	 * @param string $expected The contract's status after.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testTheOutcomeGoesBackOntoTheContract(string $type, string $waiting, string $status, string $expected): void {
		$this->contract = ['@self' => ['id' => 'c-1'], 'id' => 'c-1', 'status' => $waiting, 'decisionRef' => 'dec-1'];

		$this->listener()->handle($this->event(type: $type, status: $status));

		$this->assertNotNull($this->saved);
		$this->assertSame($expected, $this->saved['object']['status']);
		$this->assertSame($status, $this->saved['object']['decisionOutcome']);
		$this->assertSame('c-1', $this->saved['uuid']);
		$this->assertFalse($this->saved['rbac'], "decidiq's conclusion is written by the system, not as the user's edit");
	}//end testTheOutcomeGoesBackOntoTheContract()

	/**
	 * A decision the contract is not waiting on changes nothing.
	 *
	 * @return void
	 */
	public function testAnotherDecisionChangesNothing(): void {
		$this->contract = ['id' => 'c-1', 'status' => 'renewal-decision', 'decisionRef' => 'dec-2'];

		$this->listener()->handle($this->event(type: 'contract-renewal', status: 'approved'));

		$this->assertNull($this->saved);
	}//end testAnotherDecisionChangesNothing()

	/**
	 * A pending decision, or one about another schema, changes nothing.
	 *
	 * @return void
	 */
	public function testAPendingOrForeignDecisionChangesNothing(): void {
		$this->contract = ['id' => 'c-1', 'status' => 'renewal-decision', 'decisionRef' => 'dec-1'];

		$this->listener()->handle($this->event(type: 'contract-renewal', status: 'pending'));
		$this->listener()->handle($this->event(type: 'contract-renewal', status: 'approved', schema: 'case'));

		$this->assertNull($this->saved);
	}//end testAPendingOrForeignDecisionChangesNothing()

	/**
	 * The listener over this test's register.
	 *
	 * @return ContractDecisionOutcomeListener The listener.
	 */
	private function listener(): ContractDecisionOutcomeListener {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objectService());
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => $key === 'register' ? 'dossiq' : '');

		return new ContractDecisionOutcomeListener(settings: $settings, logger: $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * A concluded decision about contract c-1.
	 *
	 * @param string $type   The decision type.
	 * @param string $status decidiq's status.
	 * @param string $schema The subject schema.
	 *
	 * @return DecisionConcludedEvent The event.
	 */
	private function event(string $type, string $status, string $schema = 'supplierContract'): DecisionConcludedEvent {
		return new DecisionConcludedEvent(
			decisionId: 'dec-1',
			decisionType: $type,
			status: $status,
			outcome: $status,
			sourceApp: 'procest',
			subjectRegister: 'dossiq',
			subjectSchema: $schema,
			subjectId: 'c-1',
		);
	}//end event()

	/**
	 * An object service that reads this test's contract and records the save.
	 *
	 * @return object The service.
	 */
	private function objectService(): object {
		return new class($this) {
			/**
			 * Constructor.
			 *
			 * @param ContractDecisionOutcomeListenerTest $test The test.
			 */
			public function __construct(private readonly ContractDecisionOutcomeListenerTest $test) {
			}

			/**
			 * The contract.
			 *
			 * @param string $id            The id.
			 * @param mixed  $options       The options.
			 * @param bool   $_rbac         Whether access is checked.
			 * @param bool   $_multitenancy Whether the tenant is checked.
			 *
			 * @return JsonSerializable The contract.
			 */
			public function find(string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): JsonSerializable {
				return $this->test->stored();
			}

			/**
			 * Record the save.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param mixed                $options       The options.
			 * @param bool                 $_rbac         Whether access is checked.
			 * @param bool                 $_multitenancy Whether the tenant is checked.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): void {
				$this->test->recordSave(object: $object, uuid: $options->uuid ?? null, rbac: $_rbac);
			}
		};
	}//end objectService()

	/**
	 * The contract as the register returns it.
	 *
	 * @return JsonSerializable The contract.
	 */
	public function stored(): JsonSerializable {
		return new class($this->contract) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * The data.
			 *
			 * @return array<string, mixed> The data.
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end stored()

	/**
	 * Record a save.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string|null          $uuid   The object updated.
	 * @param bool                 $rbac   Whether access was checked.
	 *
	 * @return void
	 */
	public function recordSave(array $object, ?string $uuid, bool $rbac): void {
		$this->saved = ['object' => $object, 'uuid' => $uuid, 'rbac' => $rbac];
	}//end recordSave()
}//end class
