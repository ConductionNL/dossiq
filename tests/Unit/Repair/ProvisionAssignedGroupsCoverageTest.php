<?php

/**
 * ProvisionAssignedGroups name and refused-membership tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\ProvisionAssignedGroups;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The step's name, and an administrator the backend refuses to add.
 */
#[CoversClass(\OCA\Dossiq\Repair\ProvisionAssignedGroups::class)]
#[UsesClass(\OCA\Dossiq\Repair\MintedGroup::class)]
class ProvisionAssignedGroupsCoverageTest extends TestCase {

	/**
	 * The step names what it provisions.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new ProvisionAssignedGroups(
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(
			expected: 'Provision the Nextcloud groups Dossiq\'s shipped flows assign work to',
			actual: $step->getName()
		);
	}//end testName()

	/**
	 * A refused addition is logged per user, and the group is then reported empty.
	 *
	 * @return void
	 */
	public function testRefusedAdministratorIsLoggedAndGroupReportedEmpty(): void {
		$admin = $this->createMock(originalClassName: IUser::class);
		$admin->method('getUID')->willReturn('root');
		$adminGroup = $this->createMock(originalClassName: IGroup::class);
		$adminGroup->method('getUsers')->willReturn([$admin]);

		$minted = $this->createMock(originalClassName: IGroup::class);
		$minted->method('addUser')->willThrowException(new RuntimeException('ldap read-only'));

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$created = [];
		$groupManager->method('groupExists')->willReturnCallback(
			static function (string $groupId) use (&$created): bool {
				return $created !== [];
			}
		);
		$groupManager->method('createGroup')->willReturnCallback(
			static function (string $groupId) use (&$created, $minted): IGroup {
				$created[] = $groupId;
				return $minted;
			}
		);
		$groupManager->method('get')->with('admin')->willReturn($adminGroup);

		$warnings = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())
			->method('warning')
			->with($this->stringContains(string: 'was created but has no members'));

		(new ProvisionAssignedGroups(groupManager: $groupManager, logger: $logger))->run(output: $output);

		$this->assertCount(expectedCount: 1, haystack: $created);
		$this->assertSame(
			expected: [
				[
					'Dossiq: could not seed an administrator into the assigned group',
					['group' => $created[0], 'user' => 'root', 'exception' => 'ldap read-only'],
				],
				['Dossiq: assigned group created empty', ['group' => $created[0]]],
			],
			actual: $warnings
		);
	}//end testRefusedAdministratorIsLoggedAndGroupReportedEmpty()
}//end class
