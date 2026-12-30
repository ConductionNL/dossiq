<?php

/**
 * How dossiq hands a case move to OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\OpenRegisterCaseMoves;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The move, the system move, the off-edge move and the offered moves.
 */
#[CoversClass(\OCA\Dossiq\Lifecycle\OpenRegisterCaseMoves::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class OpenRegisterCaseMovesTest extends TestCase {

	/**
	 * A fake engine and off-edge move that record their calls.
	 *
	 * @var object
	 */
	private object $openRegister;

	/**
	 * Build the fake OpenRegister.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->openRegister = new class {
			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			/** @return array<string, mixed> */
			public function transition(string $id, string $action, array $data = [], ?IUser $actor = null): object {
				$this->calls[] = ['transition', $id, $action, $data, $actor];
				return new class {
					/** @return array<string, mixed> */
					public function jsonSerialize(): array {
						return ['id' => 'c1', 'status' => 'b'];
					}
				};
			}

			/** @return array<string, mixed> */
			public function transitionAsSystem(string $id, string $action, string $app, array $data = []): array {
				$this->calls[] = ['system', $id, $action, $app, $data];
				return ['id' => 'c1', 'status' => 'b'];
			}

			/** @return array<string, mixed> */
			public function moveOffTheEdges(string $id, string $to, string $app, string $reason): array {
				$this->calls[] = ['offEdge', $id, $to, $app, $reason];
				return ['id' => 'c1', 'status' => $to];
			}

			/** @return array<int, array<string, mixed>> */
			public function availableActions(string $id): array {
				return [['action' => 'e1', 'blocked' => false]];
			}
		};
	}//end setUp()

	/**
	 * The gateway over a container that answers the fake for every name.
	 *
	 * @param object|null       $service What the container answers; null throws.
	 * @param IUserManager|null $users   The user manager.
	 *
	 * @return OpenRegisterCaseMoves
	 */
	private function moves(?object $service, ?IUserManager $users = null): OpenRegisterCaseMoves {
		$container = $this->createMock(ContainerInterface::class);
		if ($service === null) {
			$container->method('get')->willThrowException(new RuntimeException('not found'));
		} else {
			$container->method('get')->willReturn($service);
		}

		return new OpenRegisterCaseMoves(
			container: $container,
			users: ($users ?? $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end moves()

	/**
	 * A move passes the edge, its inputs and the named user, and answers the saved case.
	 *
	 * @return void
	 */
	public function testMovePassesTheEdgeInputsAndUser(): void {
		$user  = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($user);

		$saved = $this->moves(service: $this->openRegister, users: $users)->move('c1', 'e1', ['moveComment' => 'ok'], 'alice');

		self::assertSame(['id' => 'c1', 'status' => 'b'], $saved);
		self::assertSame([['transition', 'c1', 'e1', ['moveComment' => 'ok'], $user]], $this->openRegister->calls);
	}//end testMovePassesTheEdgeInputsAndUser()

	/**
	 * Without a user the move is the session user's: no actor is passed.
	 *
	 * @return void
	 */
	public function testMoveWithoutAUserPassesNoActor(): void {
		$this->moves(service: $this->openRegister)->move('c1', 'e1');

		self::assertNull($this->openRegister->calls[0][4]);
	}//end testMoveWithoutAUserPassesNoActor()

	/**
	 * A move as a user nobody knows is refused before OpenRegister is asked.
	 *
	 * @return void
	 */
	public function testMoveAsAnUnknownUserIsRefused(): void {
		$this->expectException(RuntimeException::class);
		try {
			$this->moves(service: $this->openRegister)->move('c1', 'e1', [], 'ghost');
		} finally {
			self::assertSame([], $this->openRegister->calls);
		}
	}//end testMoveAsAnUnknownUserIsRefused()

	/**
	 * A system move names dossiq as the app that checked the caller.
	 *
	 * @return void
	 */
	public function testSystemMoveNamesDossiq(): void {
		$this->moves(service: $this->openRegister)->moveAsSystem('c1', 'e1', ['resultType' => 'r1']);

		self::assertSame([['system', 'c1', 'e1', 'dossiq', ['resultType' => 'r1']]], $this->openRegister->calls);
	}//end testSystemMoveNamesDossiq()

	/**
	 * An off-edge move names dossiq and the reason.
	 *
	 * @return void
	 */
	public function testOffEdgeMoveNamesDossiqAndTheReason(): void {
		$saved = $this->moves(service: $this->openRegister)->moveOffTheEdges('c1', 'closed', 'admin set it');

		self::assertSame('closed', $saved['status']);
		self::assertSame([['offEdge', 'c1', 'closed', 'dossiq', 'admin set it']], $this->openRegister->calls);
	}//end testOffEdgeMoveNamesDossiqAndTheReason()

	/**
	 * Without OpenRegister's engine a move fails loudly.
	 *
	 * @return void
	 */
	public function testMoveWithoutTheEngineFails(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister cannot move cases here');
		$this->moves(service: null)->move('c1', 'e1');
	}//end testMoveWithoutTheEngineFails()

	/**
	 * An OpenRegister build whose service lacks the method fails loudly too.
	 *
	 * @return void
	 */
	public function testAServiceWithoutTheMethodFails(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('has no moveOffTheEdges()');
		$this->moves(service: new \stdClass())->moveOffTheEdges('c1', 'closed', 'why');
	}//end testAServiceWithoutTheMethodFails()

	/**
	 * The offered moves are OpenRegister's answer, or null when it cannot be asked.
	 *
	 * @return void
	 */
	public function testOfferedMovesAreVerbatimOrNull(): void {
		self::assertSame([['action' => 'e1', 'blocked' => false]], $this->moves(service: $this->openRegister)->offeredMoves('c1'));
		self::assertNull($this->moves(service: null)->offeredMoves('c1'));
	}//end testOfferedMovesAreVerbatimOrNull()
	/**
	 * OpenRegister's refused off-edge move reaches the caller as a 409, other failures stay as they are.
	 *
	 * @return void
	 */
	public function testARefusedOffEdgeMoveIsA409(): void {
		$refusing = new class {
			/** @return array<string, mixed> */
			public function moveOffTheEdges(string $id, string $to, string $app, string $reason): array {
				throw new RuntimeException('lifecycle-off-edge-refused: the object\'s schema declares no lifecycle.');
			}
		};

		try {
			$this->moves(service: $refusing)->moveOffTheEdges('c1', 'closed', 'why');
			self::fail('The refusal should reach the caller.');
		} catch (\OCA\Dossiq\Exception\RefusedException $e) {
			self::assertSame(409, $e->getStatus());
			self::assertSame('lifecycle-off-edge-refused', $e->getRule());
		}

		$broken = new class {
			/** @return array<string, mixed> */
			public function moveOffTheEdges(string $id, string $to, string $app, string $reason): array {
				throw new RuntimeException('database gone');
			}
		};
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database gone');
		$this->moves(service: $broken)->moveOffTheEdges('c1', 'closed', 'why');
	}//end testARefusedOffEdgeMoveIsA409()

	/**
	 * A save stopped because no lifecycle definition moves the status is a 409; another stopped save stays as it is.
	 *
	 * @return void
	 */
	public function testAStatusWithoutALifecycleIsA409(): void {
		$stopped = static fn (string $code): object => new class($code) {
			/**
			 * Constructor.
			 *
			 * @param string $code The refusal code.
			 */
			public function __construct(private readonly string $code) {
			}

			/** @return array<string, mixed> */
			public function moveOffTheEdges(string $id, string $to, string $app, string $reason): array {
				throw new \OCA\OpenRegister\Exception\HookStoppedException(
					message: 'No lifecycle definition gives "status" its moves, so it cannot change.',
					errors: ['code' => $this->code, 'field' => 'status']
				);
			}
		};

		try {
			$this->moves(service: $stopped('lifecycle-edges-no-definition'))->moveOffTheEdges('c1', 'closed', 'why');
			self::fail('The refusal should reach the caller.');
		} catch (\OCA\Dossiq\Exception\RefusedException $e) {
			self::assertSame(409, $e->getStatus());
			self::assertSame('no-status-lifecycle', $e->getRule());
		}

		$this->expectException(\OCA\OpenRegister\Exception\HookStoppedException::class);
		$this->moves(service: $stopped('immutable'))->moveOffTheEdges('c1', 'closed', 'why');
	}//end testAStatusWithoutALifecycleIsA409()
	/**
	 * A save the move stamp stopped with a refusal reaches the caller as that refusal, on every kind of move.
	 *
	 * @return void
	 */
	public function testAStampRefusalIsTheRefusalAgain(): void {
		$stopped = new class {
			/** @return never */
			private function stop(): never {
				throw new \OCA\OpenRegister\Exception\HookStoppedException(
					message: 'Pick a result before closing this case.',
					errors: ['code' => 'result-type-required', 'status' => 422]
				);
			}

			/** @return never */
			public function transition(string $id, string $action, array $data = [], ?IUser $actor = null): never {
				$this->stop();
			}

			/** @return never */
			public function transitionAsSystem(string $id, string $action, string $app, array $data = []): never {
				$this->stop();
			}

			/** @return never */
			public function moveOffTheEdges(string $id, string $to, string $app, string $reason): never {
				$this->stop();
			}
		};
		$moves = $this->moves(service: $stopped);

		foreach ([
			static fn () => $moves->move('c1', 'e1'),
			static fn () => $moves->moveAsSystem('c1', 'e1'),
			static fn () => $moves->moveOffTheEdges('c1', 'closed', 'why'),
		] as $move) {
			try {
				$move();
				self::fail('The refusal should reach the caller.');
			} catch (\OCA\Dossiq\Exception\RefusedException $e) {
				self::assertSame(422, $e->getStatus());
				self::assertSame('result-type-required', $e->getRule());
				self::assertSame('Pick a result before closing this case.', $e->getSentence());
			}
		}
	}//end testAStampRefusalIsTheRefusalAgain()

	/**
	 * A stopped save whose status is not a refusal's stays as it is.
	 *
	 * @return void
	 */
	public function testAStopWithoutARefusalStatusStaysAsItIs(): void {
		$stopped = new class {
			/** @return never */
			public function transition(string $id, string $action, array $data = [], ?IUser $actor = null): never {
				throw new \OCA\OpenRegister\Exception\HookStoppedException(
					message: 'Stopped.',
					errors: ['code' => 'something', 'status' => 500]
				);
			}
		};

		$this->expectException(\OCA\OpenRegister\Exception\HookStoppedException::class);
		$this->moves(service: $stopped)->move('c1', 'e1');
	}//end testAStopWithoutARefusalStatusStaysAsItIs()

	/**
	 * An answer that is no list offers no moves, and a move that answers no case fails loudly.
	 *
	 * @return void
	 */
	public function testANonArrayAnswerIsNoMovesAndNoCase(): void {
		$odd = new class {
			/** @return string */
			public function availableActions(string $id): string {
				return 'none';
			}

			/** @return null */
			public function transitionAsSystem(string $id, string $action, string $app, array $data = []): mixed {
				return null;
			}
		};

		self::assertNull($this->moves(service: $odd)->offeredMoves('c1'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister answered no case after the move.');
		$this->moves(service: $odd)->moveAsSystem('c1', 'e1');
	}//end testANonArrayAnswerIsNoMovesAndNoCase()
}//end class
