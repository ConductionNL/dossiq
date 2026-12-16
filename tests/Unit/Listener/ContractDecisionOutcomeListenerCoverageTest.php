<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Decidiq\Event\DecisionConcludedEvent;
use OCA\Dossiq\Listener\ContractDecisionOutcomeListener;
use OCA\Dossiq\Service\SettingsService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The edges of writing decidiq's outcome back onto a contract: absent register, odd events, odd answers.
 */
#[CoversClass(ContractDecisionOutcomeListener::class)]
class ContractDecisionOutcomeListenerCoverageTest extends TestCase {

	/**
	 * A register that fails while reading is logged, not thrown into decidiq's dispatch.
	 *
	 * @return void
	 */
	public function testARegisterFailureIsLoggedNotThrown(): void {
		$service = $this->objectService(find: static function (): never {
			throw new RuntimeException('database gone');
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be written onto the contract'),
			['exception' => 'database gone']
		);

		$this->listener(objectService: $service, logger: $logger)->handle($this->event(type: 'contract-renewal'));

		$this->assertSame([], $service->saved);
	}//end testARegisterFailureIsLoggedNotThrown()

	/**
	 * Without OpenRegister nothing is read and nothing fails.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingHappens(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->listener(objectService: null, logger: $logger)->handle($this->event(type: 'contract-renewal'));
	}//end testWithoutOpenRegisterNothingHappens()

	/**
	 * A decision type that is not a contract's does not reach the register.
	 *
	 * @return void
	 */
	public function testAForeignDecisionTypeDoesNotReachTheRegister(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->expects($this->never())->method('getObjectService');

		$listener = new ContractDecisionOutcomeListener(settings: $settings, logger: $this->createMock(LoggerInterface::class));
		$listener->handle($this->event(type: 'subsidy-grant'));
	}//end testAForeignDecisionTypeDoesNotReachTheRegister()

	/**
	 * An event without decidiq's getters is not a contract's decision.
	 *
	 * @return void
	 */
	public function testAnEventWithoutGettersIsIgnored(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->expects($this->never())->method('getObjectService');

		$listener = new ContractDecisionOutcomeListener(settings: $settings, logger: $this->createMock(LoggerInterface::class));
		$listener->handle(new Event());
	}//end testAnEventWithoutGettersIsIgnored()

	/**
	 * A register answer that is not an object reads as no contract, so nothing is saved.
	 *
	 * @return void
	 */
	public function testANonObjectAnswerSavesNothing(): void {
		$service = $this->objectService(find: static fn (): string => 'not an object');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->listener(objectService: $service, logger: $logger)->handle($this->event(type: 'contract-termination'));

		$this->assertSame(1, $service->finds);
		$this->assertSame([], $service->saved);
	}//end testANonObjectAnswerSavesNothing()

	/**
	 * The listener over an object service.
	 *
	 * @param object|null     $objectService The object service, or null when OpenRegister is absent.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return ContractDecisionOutcomeListener The listener.
	 */
	private function listener(?object $objectService, LoggerInterface $logger): ContractDecisionOutcomeListener {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key): string => $key === 'register' ? 'dossiq' : '');

		return new ContractDecisionOutcomeListener(settings: $settings, logger: $logger);
	}//end listener()

	/**
	 * An approved decision about contract c-1.
	 *
	 * @param string $type The decision type.
	 *
	 * @return DecisionConcludedEvent The event.
	 */
	private function event(string $type): DecisionConcludedEvent {
		return new DecisionConcludedEvent(
			decisionId: 'dec-1',
			decisionType: $type,
			status: 'approved',
			outcome: 'approved',
			sourceApp: 'procest',
			subjectRegister: 'dossiq',
			subjectSchema: 'supplierContract',
			subjectId: 'c-1',
		);
	}//end event()

	/**
	 * An object service whose find answers through a callback and which records saves.
	 *
	 * @param callable $find The find answer.
	 *
	 * @return object The service.
	 */
	private function objectService(callable $find): object {
		return new class($find) {
			/**
			 * How many finds were made.
			 *
			 * @var int
			 */
			public int $finds = 0;

			/**
			 * The saved objects.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param callable $find The find answer.
			 */
			public function __construct(private $find) {
			}

			/**
			 * The contract.
			 *
			 * @param string $id            The id.
			 * @param mixed  $options       The options.
			 * @param bool   $_rbac         Whether access is checked.
			 * @param bool   $_multitenancy Whether the tenant is checked.
			 *
			 * @return mixed The answer.
			 */
			public function find(string $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
				$this->finds++;
				return ($this->find)();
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
				$this->saved[] = $object;
			}
		};
	}//end objectService()
}//end class
