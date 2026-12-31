<?php

/**
 * CustodyNames test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Custody
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md#requirement-case-ownership-is-a-dated-chain-of-holdings-req-cus-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Custody;

use OCA\Dossiq\Service\Custody\CustodyNames;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A custody row names its unit and people by display name beside their ids (board DqCaseArchiving, Bewaring).
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Custody\CustodyNames::class)]
class CustodyNamesTest extends TestCase {

	/**
	 * The names under test, over a unit "zuiddrecht-kcc" (KCC) and two people.
	 *
	 * @return CustodyNames The names.
	 */
	private function names(): CustodyNames {
		$group = $this->createMock(IGroup::class);
		$group->method('getDisplayName')->willReturn('KCC');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			static fn (string $gid): ?IGroup => ($gid === 'zuiddrecht-kcc' ? $group : null)
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(
			static fn (string $uid): ?string => (['daan.verbeek' => 'Daan Verbeek', 'marloes.bakker' => 'Marloes Bakker'][$uid] ?? null)
		);

		return new CustodyNames(userManager: $users, groupManager: $groups);
	}//end names()

	/**
	 * A holding reads its unit and its handler by display name; the ids stay.
	 *
	 * @return void
	 */
	public function testAHoldingNamesItsUnitAndHandler(): void {
		$rows = $this->names()->withNames(
			rows: [['organisationUnit' => 'zuiddrecht-kcc', 'handler' => 'daan.verbeek', 'movedBy' => 'daan.verbeek', 'open' => false]]
		);

		$this->assertSame('KCC', $rows[0]['organisationUnitName']);
		$this->assertSame('Daan Verbeek', $rows[0]['handlerName']);
		$this->assertSame('Daan Verbeek', $rows[0]['movedByName']);
		$this->assertSame('zuiddrecht-kcc', $rows[0]['organisationUnit']);
		$this->assertFalse($rows[0]['open']);
	}//end testAHoldingNamesItsUnitAndHandler()

	/**
	 * A request names who asks; a unit or person Nextcloud does not know keeps its id; an empty value gets no name.
	 *
	 * @return void
	 */
	public function testARequestNamesItsAskerAndUnknownIdsStay(): void {
		$row = $this->names()->rowWithNames(
			row: ['requestedBy' => 'marloes.bakker', 'unit' => 'gone-unit', 'holder' => 'left.user', 'answeredBy' => '']
		);

		$this->assertSame('Marloes Bakker', $row['requestedByName']);
		$this->assertSame('gone-unit', $row['unitName']);
		$this->assertSame('left.user', $row['holderName']);
		$this->assertArrayNotHasKey('answeredByName', $row);
	}//end testARequestNamesItsAskerAndUnknownIdsStay()

	/**
	 * No row stays no row (no open holding).
	 *
	 * @return void
	 */
	public function testNoRowStaysNull(): void {
		$this->assertNull($this->names()->rowWithNames(row: null));
	}//end testNoRowStaysNull()
}//end class
