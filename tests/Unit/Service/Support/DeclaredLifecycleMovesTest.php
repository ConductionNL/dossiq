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
}//end class
