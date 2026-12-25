<?php

/**
 * DeclaredLifecycleMoves reads OpenRegister's available actions and holds no table of its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\DeclaredLifecycleMoves;
use OCA\Dossiq\Service\Support\SystemOperation;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class DeclaredLifecycleMovesTest extends TestCase {

	/**
	 * The moves under test, answering with the given actions (or throwing).
	 *
	 * @param array<int, array<string, mixed>>|RuntimeException $answer    What OpenRegister answers.
	 * @param bool                                              $available Whether the port exists.
	 * @param LoggerInterface|null                              $logger    The logger.
	 *
	 * @return DeclaredLifecycleMoves
	 */
	private function moves(array|RuntimeException $answer, bool $available = true, ?LoggerInterface $logger = null): DeclaredLifecycleMoves {
		return new class($this->createMock(ContainerInterface::class), ($logger ?? $this->createMock(LoggerInterface::class)), $answer, $available) extends DeclaredLifecycleMoves {
			public function __construct(ContainerInterface $container, LoggerInterface $logger, private array|RuntimeException $answer, private bool $available) {
				parent::__construct(container: $container, logger: $logger);
			}

			protected function portAvailable(): bool {
				return $this->available;
			}

			protected function actions(string $objectId): array {
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end moves()

	public function testAMoveTheRegisterListsIsAllowed(): void {
		$moves = $this->moves(answer: [['action' => 'send', 'to' => 'sent', 'inputs' => []]]);
		$this->assertTrue($moves->allows(objectId: 'b-1', to: 'sent'));
		$this->assertFalse($moves->allows(objectId: 'b-1', to: 'archived'));
	}//end testAMoveTheRegisterListsIsAllowed()

	/**
	 * The allowed targets are the moves the register lists, without the blocked ones; none without the port.
	 *
	 * @return void
	 */
	public function testTheAllowedTargetsLeaveOutBlockedMoves(): void {
		$answer = [['to' => 'sent'], ['to' => 'withdrawn', 'blocked' => true], ['to' => 'archived']];

		$this->assertSame(['sent', 'archived'], $this->moves(answer: $answer)->allowedTargets(objectId: 'd-1'));
		$this->assertSame([], $this->moves(answer: $answer, available: false)->allowedTargets(objectId: 'd-1'));
	}

	public function testABlockedMoveIsNotAllowed(): void {
		$moves = $this->moves(answer: [['action' => 'send', 'to' => 'sent', 'blocked' => true]]);
		$this->assertFalse($moves->allows(objectId: 'b-1', to: 'sent'));
	}//end testABlockedMoveIsNotAllowed()

	public function testAnObjectOpenRegisterCannotAnswerForIsRefusedAsAnInvalidTransition(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$moves = $this->moves(answer: new RuntimeException('not found'), logger: $logger);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');
		$moves->allows(objectId: 'b-1', to: 'sent');
	}//end testAnObjectOpenRegisterCannotAnswerForIsRefusedAsAnInvalidTransition()

	public function testWithoutThePortTheSaveIsLeftToRefuse(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$moves = $this->moves(answer: [], available: false, logger: $logger);
		$this->assertTrue($moves->allows(objectId: 'b-1', to: 'sent'));
	}//end testWithoutThePortTheSaveIsLeftToRefuse()

	/**
	 * The real port probe: this unit suite has no LifecycleActionsInterface, so the move is allowed and the container is never asked.
	 *
	 * @return void
	 */
	public function testTheRealProbeFindsNoPortWithoutOpenRegister(): void {
		$this->assertFalse(interface_exists(DeclaredLifecycleMoves::PORT));
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: OpenRegister has no LifecycleActionsInterface; the move is left to the save to refuse',
			['to' => 'sent']
		);

		$moves = new DeclaredLifecycleMoves(container: $container, logger: $logger);

		$this->assertTrue($moves->allows(objectId: 'b-1', to: 'sent'));
	}//end testTheRealProbeFindsNoPortWithoutOpenRegister()
	/**
	 * The real read: the port comes from the container and is asked inside
	 * OpenRegister's system scope, for this object.
	 *
	 * Runs in its own process because it defines a stand-in for
	 * SystemOperationContext, which no other test may see.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testActionsAskThePortInsideTheSystemScope(): void {
		$this->assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'));
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static int $runs = 0;'
			. 'public static function run(callable $write): mixed { self::$runs++; return $write(); } }'
		);

		$port = new class {
			/** @var array<int, string> */
			public array $asked = [];

			/**
			 * @param string $objectId The object.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function availableActions(string $objectId): array {
				$this->asked[] = $objectId;
				return [['action' => 'send', 'to' => 'sent']];
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(DeclaredLifecycleMoves::PORT)->willReturn($port);

		$moves = new DeclaredLifecycleMoves(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$actions = (new \ReflectionMethod($moves, 'actions'))->invoke($moves, 'b-7');

		$this->assertSame(expected: [['action' => 'send', 'to' => 'sent']], actual: $actions);
		$this->assertSame(expected: ['b-7'], actual: $port->asked);
		$this->assertSame(expected: 1, actual: \OCA\OpenRegister\Service\SystemOperationContext::$runs);
	}//end testActionsAskThePortInsideTheSystemScope()

	/**
	 * Against an OpenRegister with the scope contract, the port is asked
	 * inside the contract's instance run(), never a static call.
	 *
	 * Runs in its own process because it defines a stand-in for the contract.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testActionsAskThePortInsideTheScopeContract(): void {
		$this->assertFalse(condition: interface_exists(SystemOperation::CONTRACT));
		eval(
			'namespace OCA\\OpenRegister\\Kernel\\Contracts;'
			. 'interface SystemOperationContextInterface {'
			. 'public function run(callable $operation);'
			. 'public function isActive(): bool; }'
		);
		$scope = eval(
			'return new class implements \\OCA\\OpenRegister\\Kernel\\Contracts\\SystemOperationContextInterface {'
			. 'public int $runs = 0;'
			. 'public function run(callable $operation) { $this->runs++; return $operation(); }'
			. 'public function isActive(): bool { return false; } };'
		);

		$port = new class {
			/** @var array<int, string> */
			public array $asked = [];

			/**
			 * @param string $objectId The object.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function availableActions(string $objectId): array {
				$this->asked[] = $objectId;
				return [['action' => 'close', 'to' => 'closed']];
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[DeclaredLifecycleMoves::PORT, $port],
				[SystemOperation::CONTRACT, $scope],
			]
		);

		$moves = new DeclaredLifecycleMoves(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$actions = (new \ReflectionMethod($moves, 'actions'))->invoke($moves, 'b-9');

		$this->assertSame(expected: [['action' => 'close', 'to' => 'closed']], actual: $actions);
		$this->assertSame(expected: ['b-9'], actual: $port->asked);
		$this->assertSame(expected: 1, actual: $scope->runs);
		$this->assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'));

		// The port plus the contract alone (no pre-contract static class) is enough to ask.
		eval('namespace OCA\\OpenRegister\\Kernel\\Contracts; interface LifecycleActionsInterface {}');
		$this->assertTrue(condition: (new \ReflectionMethod($moves, 'portAvailable'))->invoke($moves));
	}//end testActionsAskThePortInsideTheScopeContract()
}//end class
