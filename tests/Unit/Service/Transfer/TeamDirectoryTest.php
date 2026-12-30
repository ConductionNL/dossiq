<?php

/**
 * Unit tests for the team directory: whether a team exists and whether a person holds it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Transfer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transfer;

use OCA\Dossiq\Service\Transfer\TeamDirectory;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Transfer\TeamDirectory::class)]
class TeamDirectoryTest extends TestCase {

	/**
	 * A blank team never exists and is not asked of the group manager; a named one is asked trimmed.
	 *
	 * @return void
	 */
	public function testExistsAsksTheGroupManagerOnlyForANamedTeam(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('groupExists')->with('intake')->willReturn(true);
		$directory = new TeamDirectory(groups: $groups);

		self::assertFalse(condition: $directory->exists(team: '  '));
		self::assertTrue(condition: $directory->exists(team: ' intake '));
	}//end testExistsAsksTheGroupManagerOnlyForANamedTeam()

	/**
	 * A blank person or team holds nothing; otherwise membership is the group manager's answer.
	 *
	 * @return void
	 */
	public function testHoldsAsksMembershipOnlyForANamedPersonAndTeam(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('isInGroup')->with('alice', 'intake')->willReturn(true);
		$directory = new TeamDirectory(groups: $groups);

		self::assertFalse(condition: $directory->holds(uid: '', team: 'intake'));
		self::assertFalse(condition: $directory->holds(uid: 'alice', team: ' '));
		self::assertTrue(condition: $directory->holds(uid: ' alice ', team: ' intake '));
	}//end testHoldsAsksMembershipOnlyForANamedPersonAndTeam()
}//end class
