<?php

/**
 * Unit tests for AssigneeOrAdminGuard.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use Exception;
use OCA\Dossiq\Service\Support\AssigneeOrAdminGuard;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Who may change a case.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Support\AssigneeOrAdminGuard::class)]
class AssigneeOrAdminGuardTest extends TestCase {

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
	 * @return AssigneeOrAdminGuard The guard.
	 */
	private function guard(array $admins, ?LoggerInterface $logger = null): AssigneeOrAdminGuard {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => in_array($userId, $admins, true));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCP\IGroupManager')->willReturn($groups);

		return new AssigneeOrAdminGuard(container: $container, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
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
		(new AssigneeOrAdminGuard(container: $container, logger: $logger))->authorize(case: [], user: $this->user(uid: 'bob'));
	}//end testAnUnresolvableGroupManagerRefuses()
}//end class
