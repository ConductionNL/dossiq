<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Contract;

use JsonSerializable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ContractDecisionDelegationInterface;
use OCA\Dossiq\Service\Access\ObjectActionRight;
use OCA\Dossiq\Service\Contract\ContractDecisionRequester;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A contract asks decidiq for its renewal or termination, and waits on it (#6041).
 */
#[CoversClass(ContractDecisionRequester::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class ContractDecisionRequesterTest extends TestCase {

	/**
	 * The contract the register holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $contract = [];

	/**
	 * What was saved, or null when nothing was.
	 *
	 * @var array{object: array<string, mixed>, uuid: string|null}|null
	 */
	private ?array $saved = null;

	/**
	 * The decisions raised: decision type, case, contract and subject.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $raised = [];

	/**
	 * Whether the caller may update the contract.
	 *
	 * @var bool
	 */
	private bool $mayUpdate = true;

	/**
	 * Whether decidiq takes the request.
	 *
	 * @var bool
	 */
	private bool $decidiqAnswers = true;

	/**
	 * How the register misbehaves: '', 'no-service', 'find-throws', 'save-throws' or 'save-scalar'.
	 *
	 * @var string
	 */
	private string $registerFault = '';

	/**
	 * An active contract with no case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->contract = [
			'@self' => ['id' => 'c-1', 'schema' => 'supplierContract'],
			'id' => 'c-1',
			'subject' => 'Cloudhosting',
			'number' => 'C-2026-01',
			'status' => 'active',
			'decisionOutcome' => 'rejected',
		];
	}//end setUp()

	/**
	 * A renewal raises decidiq's contract-renewal decision about the contract, then marks the contract as waiting on it.
	 *
	 * @return void
	 */
	public function testARenewalIsRaisedAndTheContractWaitsOnIt(): void {
		$answer = $this->requester()->request(contractId: 'c-1', kind: 'renewal', userId: 'anna');

		$this->assertCount(1, $this->raised);
		$this->assertSame('contract-renewal', $this->raised[0]['decisionType']);
		$this->assertSame('', $this->raised[0]['caseRef']);
		$this->assertSame('c-1', $this->raised[0]['contractRef']);
		$this->assertSame('supplierContract', $this->raised[0]['subject']['subjectSchema']);
		$this->assertSame('Cloudhosting', $this->raised[0]['subject']['subjectLabel']);
		$this->assertSame('anna', $this->raised[0]['mandateContext']['requestedBy']);

		$this->assertNotNull($this->saved);
		$this->assertSame('c-1', $this->saved['uuid']);
		$this->assertSame('renewal-decision', $this->saved['object']['status']);
		$this->assertSame('dec-1', $this->saved['object']['decisionRef']);
		$this->assertArrayNotHasKey('decisionOutcome', $this->saved['object'], 'an earlier outcome goes: this decision is open');
		$this->assertArrayNotHasKey('@self', $this->saved['object']);
		$this->assertSame('dec-1', $answer['decisionRef']);
	}//end testARenewalIsRaisedAndTheContractWaitsOnIt()

	/**
	 * A termination of a contract on a procurement case is raised on that case.
	 *
	 * @return void
	 */
	public function testATerminationIsRaisedOnTheProcurementCase(): void {
		$this->contract['caseRef'] = 'case-9';
		$this->contract['status'] = 'ending';

		$this->requester()->request(contractId: 'c-1', kind: 'termination', userId: 'anna');

		$this->assertSame('contract-termination', $this->raised[0]['decisionType']);
		$this->assertSame('case-9', $this->raised[0]['caseRef']);
		$this->assertSame('termination-decision', $this->saved['object']['status']);
	}//end testATerminationIsRaisedOnTheProcurementCase()

	/**
	 * Without decidiq nothing is approved and the contract stays as it was.
	 *
	 * @return void
	 */
	public function testWithoutDecidiqNothingChanges(): void {
		$this->decidiqAnswers = false;

		$refusal = $this->refusal(kind: 'renewal');

		$this->assertSame(RefusedException::STATUS_INDETERMINATE, $refusal->getStatus());
		$this->assertSame('contract-decision-unavailable', $refusal->getRule());
		$this->assertNull($this->saved);
	}//end testWithoutDecidiqNothingChanges()

	/**
	 * A caller who may not change the contract asks nothing.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotChangeTheContractIsRefused(): void {
		$this->mayUpdate = false;

		$refusal = $this->refusal(kind: 'renewal');

		$this->assertSame(RefusedException::STATUS_FORBIDDEN, $refusal->getStatus());
		$this->assertSame([], $this->raised);
		$this->assertNull($this->saved);
	}//end testACallerWhoMayNotChangeTheContractIsRefused()

	/**
	 * A contract already waiting on a decision is not asked about again.
	 *
	 * @return void
	 */
	public function testAContractAlreadyWaitingIsRefused(): void {
		$this->contract['status'] = 'termination-decision';

		$refusal = $this->refusal(kind: 'renewal');

		$this->assertSame(RefusedException::STATUS_REFUSED, $refusal->getStatus());
		$this->assertSame([], $this->raised);
	}//end testAContractAlreadyWaitingIsRefused()

	/**
	 * Only a renewal or a termination can be asked for.
	 *
	 * @return void
	 */
	public function testAnUnknownKindIsRefused(): void {
		$refusal = $this->refusal(kind: 'extension');

		$this->assertSame(RefusedException::STATUS_UNPROCESSABLE, $refusal->getStatus());
		$this->assertSame([], $this->raised);
	}//end testAnUnknownKindIsRefused()

	/**
	 * A contract the caller cannot read is not found.
	 *
	 * @return void
	 */
	public function testAnUnreadableContractIsNotFound(): void {
		$this->contract = [];

		$this->assertSame(404, $this->refusal(kind: 'renewal')->getStatus());
	}//end testAnUnreadableContractIsNotFound()

	/**
	 * A contract the register fails to read is not found, and decidiq is not asked.
	 *
	 * @return void
	 */
	public function testAContractTheRegisterFailsToReadIsNotFound(): void {
		$this->registerFault = 'find-throws';

		$refusal = $this->refusal(kind: 'renewal');

		$this->assertSame(404, $refusal->getStatus());
		$this->assertSame('contract-not-found', $refusal->getRule());
		$this->assertSame([], $this->raised);
	}//end testAContractTheRegisterFailsToReadIsNotFound()

	/**
	 * Without OpenRegister nothing is asked.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsAsked(): void {
		$this->registerFault = 'no-service';

		$refusal = $this->refusal(kind: 'renewal');

		$this->assertSame(RefusedException::STATUS_INDETERMINATE, $refusal->getStatus());
		$this->assertSame('register-unavailable', $refusal->getRule());
		$this->assertSame([], $this->raised);
	}//end testWithoutOpenRegisterNothingIsAsked()

	/**
	 * When the contract cannot be marked after decidiq took the request, the refusal says so and keeps the cause.
	 *
	 * @return void
	 */
	public function testAFailedSaveAfterDecidiqTookItIsIndeterminate(): void {
		$this->registerFault = 'save-throws';

		$refusal = $this->refusal(kind: 'termination');

		$this->assertSame(RefusedException::STATUS_INDETERMINATE, $refusal->getStatus());
		$this->assertSame('contract-decision-not-recorded', $refusal->getRule());
		$this->assertInstanceOf(RuntimeException::class, $refusal->getPrevious());
		$this->assertSame('disk full', $refusal->getPrevious()->getMessage());
		$this->assertCount(1, $this->raised, 'decidiq already has the request');
	}//end testAFailedSaveAfterDecidiqTookItIsIndeterminate()

	/**
	 * A save answer that is not an object's data reads as an empty contract.
	 *
	 * @return void
	 */
	public function testASaveAnswerThatIsNoObjectReadsAsEmpty(): void {
		$this->registerFault = 'save-scalar';

		$answer = $this->requester()->request(contractId: 'c-1', kind: 'renewal', userId: 'anna');

		$this->assertSame([], $answer['contract']);
		$this->assertSame('dec-1', $answer['decisionRef']);
	}//end testASaveAnswerThatIsNoObjectReadsAsEmpty()

	/**
	 * The refusal a request answers with.
	 *
	 * @param string $kind The kind asked for.
	 *
	 * @return RefusedException The refusal.
	 */
	private function refusal(string $kind): RefusedException {
		try {
			$this->requester()->request(contractId: 'c-1', kind: $kind, userId: 'anna');
		} catch (RefusedException $e) {
			return $e;
		}

		$this->fail('The request was not refused.');
	}//end refusal()

	/**
	 * The requester over this test's register, rights and decidiq.
	 *
	 * @return ContractDecisionRequester The requester.
	 */
	private function requester(): ContractDecisionRequester {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->registerFault === 'no-service' ? null : $this->objectService());
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => $key === 'register' ? 'dossiq' : '');

		$right = $this->createMock(ObjectActionRight::class);
		$right->method('permits')->willReturnCallback(fn (): bool => $this->mayUpdate);

		$delegation = $this->createMock(ContractDecisionDelegationInterface::class);
		$delegation->method('raiseContractDecision')->willReturnCallback(
			function (array $refs, array $subject, array $mandateContext): string {
				['caseRef' => $caseRef, 'contractRef' => $contractRef, 'decisionType' => $decisionType] = $refs;
				if ($this->decidiqAnswers === false) {
					throw new RuntimeException('decidiq is not installed');
				}

				$this->raised[] = compact('caseRef', 'contractRef', 'decisionType', 'subject', 'mandateContext');
				return 'dec-1';
			}
		);

		return new ContractDecisionRequester(settings: $settings, delegation: $delegation, right: $right);
	}//end requester()

	/**
	 * An object service that reads this test's contract and records the save.
	 *
	 * @return object The service.
	 */
	private function objectService(): object {
		$test = $this;
		return new class($test) {
			/**
			 * Constructor.
			 *
			 * @param ContractDecisionRequesterTest $test The test.
			 */
			public function __construct(private readonly ContractDecisionRequesterTest $test) {
			}

			/**
			 * The contract.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return JsonSerializable The contract.
			 */
			public function find(string $id, mixed $options = null): JsonSerializable {
				if ($this->test->fault() === 'find-throws') {
					throw new RuntimeException('database gone');
				}

				return $this->test->stored();
			}

			/**
			 * Record the save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return mixed The object as stored.
			 */
			public function saveObject(array $object, mixed $options = null): mixed {
				if ($this->test->fault() === 'save-throws') {
					throw new RuntimeException('disk full');
				}

				if ($this->test->fault() === 'save-scalar') {
					return true;
				}

				return $this->test->recordSave(object: $object, uuid: $options->uuid ?? null);
			}
		};
	}//end objectService()

	/**
	 * How the register misbehaves in this test.
	 *
	 * @return string The fault, or '' for none.
	 */
	public function fault(): string {
		return $this->registerFault;
	}//end fault()

	/**
	 * The contract as the register returns it.
	 *
	 * @return JsonSerializable The contract.
	 */
	public function stored(): JsonSerializable {
		return $this->entity(data: $this->contract);
	}//end stored()

	/**
	 * Record a save.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string|null          $uuid   The object updated.
	 *
	 * @return JsonSerializable The object as stored.
	 */
	public function recordSave(array $object, ?string $uuid): JsonSerializable {
		$this->saved = ['object' => $object, 'uuid' => $uuid];
		return $this->entity(data: $object);
	}//end recordSave()

	/**
	 * A register row.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return JsonSerializable The row.
	 */
	private function entity(array $data): JsonSerializable {
		return new class($data) implements JsonSerializable {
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
	}//end entity()
}//end class
