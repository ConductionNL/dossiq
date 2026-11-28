<?php

/**
 * Unit tests for DsoMutationGuard.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use Exception;
use OCA\Dossiq\Service\Dso\DsoMutationGuard;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Who may change a DSO case.
 *
 * @covers \OCA\Dossiq\Service\Dso\DsoMutationGuard
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class DsoMutationGuardTest extends TestCase {

	/**
	 * A user with this id.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A guard whose group manager calls these users administrators.
	 *
	 * @param array<int, string>   $admins The administrator ids.
	 * @param LoggerInterface|null $logger The logger, a mock when null.
	 *
	 * @return DsoMutationGuard The guard.
	 */
	private function guard(array $admins, ?LoggerInterface $logger = null): DsoMutationGuard {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => in_array($userId, $admins, true));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCP\IGroupManager')->willReturn($groups);

		return new DsoMutationGuard(container: $container, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
	}//end guard()

	/**
	 * The assignee, under any of the three field names, and an administrator may change the case.
	 *
	 * @return void
	 */
	public function testTheAssigneeAndAnAdministratorPass(): void {
		$guard = $this->guard(admins: ['admin']);

		$guard->authorize(case: ['assignee' => 'alice'], user: $this->user(uid: 'alice'));
		$guard->authorize(case: ['assigneeUserId' => 'alice'], user: $this->user(uid: 'alice'));
		$guard->authorize(case: ['handler' => 'alice'], user: $this->user(uid: 'alice'));
		$guard->authorize(case: ['assignee' => 'alice'], user: $this->user(uid: 'admin'));

		$this->addToAssertionCount(count: 4);
	}//end testTheAssigneeAndAnAdministratorPass()

	/**
	 * Anyone else is refused.
	 *
	 * @return void
	 */
	public function testAnyoneElseIsRefused(): void {
		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Not authorized');

		$this->guard(admins: ['admin'])->authorize(case: ['assignee' => 'alice'], user: $this->user(uid: 'bob'));
	}//end testAnyoneElseIsRefused()

	/**
	 * A group manager that cannot be resolved is logged, and the change is refused.
	 *
	 * @return void
	 */
	public function testAnUnresolvableGroupManagerRefuses(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no container'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'Dossiq DsoCaseService: could not resolve IGroupManager for auth check: no container',
			['app' => 'dossiq']
		);

		$this->expectExceptionMessage(message: 'Not authorized');
		(new DsoMutationGuard(container: $container, logger: $logger))->authorize(case: [], user: $this->user(uid: 'bob'));
	}//end testAnUnresolvableGroupManagerRefuses()
}//end class
