<?php

/**
 * StatusActionKeys unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Listener\Support\StatusActionKeys;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Listener\Support\StatusActionKeys
 */
class StatusActionKeysTest extends TestCase {

	/**
	 * A button entry.
	 */
	private const BUTTON = ['label' => 'Stuur de ontbrekende stukken', 'kind' => 'task', 'target' => 'aanvulling'];

	/**
	 * The statuses of a permit case type.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const STATUSES = [
		['id' => 'st-ontvangen', 'name' => ['nl' => 'Ontvangen', 'en' => 'Received'], 'role' => 'intake', 'order' => 1],
		['id' => 'st-behandeling', 'name' => ['nl' => 'In behandeling', 'en' => 'In progress'], 'role' => 'in-progress', 'order' => 2],
		['id' => 'st-besluit', 'name' => 'Besluitvorming', 'role' => 'review', 'order' => 3],
	];

	/**
	 * A role key gets the uuid of the status with that role, and stays itself.
	 *
	 * @return void
	 */
	public function testARoleKeyGetsTheUuidOfItsStatus(): void {
		$keyed = (new StatusActionKeys())->keyed(actions: ['in-progress' => self::BUTTON], statuses: self::STATUSES);

		$this->assertSame(['in-progress' => self::BUTTON, 'st-behandeling' => self::BUTTON], $keyed);
	}//end testARoleKeyGetsTheUuidOfItsStatus()

	/**
	 * A name key matches a name in any language, whatever its case.
	 *
	 * @return void
	 */
	public function testANameKeyMatchesInAnyLanguage(): void {
		$keys = new StatusActionKeys();

		$this->assertArrayHasKey('st-behandeling', $keys->keyed(actions: ['in behandeling' => self::BUTTON], statuses: self::STATUSES));
		$this->assertArrayHasKey('st-ontvangen', $keys->keyed(actions: ['Received' => self::BUTTON], statuses: self::STATUSES));
		$this->assertArrayHasKey('st-besluit', $keys->keyed(actions: ['Besluitvorming' => self::BUTTON], statuses: self::STATUSES));
	}//end testANameKeyMatchesInAnyLanguage()

	/**
	 * A role wins over a name, and of two statuses with the role the lowest order is meant.
	 *
	 * @return void
	 */
	public function testARoleWinsAndTheLowestOrderIsMeant(): void {
		$statuses = [
			['id' => 'st-later', 'name' => 'Toets', 'role' => 'in-progress', 'order' => 5],
			['id' => 'st-named', 'name' => 'in-progress', 'role' => 'intake', 'order' => 1],
			['id' => 'st-first', 'name' => 'Onderzoek', 'role' => 'in-progress', 'order' => 2],
		];

		$keyed = (new StatusActionKeys())->keyed(actions: ['in-progress' => self::BUTTON], statuses: $statuses);

		$this->assertSame(['in-progress', 'st-first'], array_keys($keyed));
	}//end testARoleWinsAndTheLowestOrderIsMeant()

	/**
	 * A uuid key, a key that names no status and an entry that is no object add nothing.
	 *
	 * @return void
	 */
	public function testWhatNamesNoStatusAddsNothing(): void {
		$actions = ['st-besluit' => self::BUTTON, 'ingetrokken' => self::BUTTON, 'intake' => 'not an entry'];

		$this->assertSame($actions, (new StatusActionKeys())->keyed(actions: $actions, statuses: self::STATUSES));
		$this->assertSame(['in-progress' => self::BUTTON], (new StatusActionKeys())->keyed(actions: ['in-progress' => self::BUTTON], statuses: []));
	}//end testWhatNamesNoStatusAddsNothing()

	/**
	 * A uuid key a role also names follows the role's entry, so an edit of the role key reaches the portal.
	 *
	 * @return void
	 */
	public function testTheUuidKeyFollowsItsRole(): void {
		$old = ['label' => 'Oud', 'kind' => 'page', 'target' => '/oud'];

		$keyed = (new StatusActionKeys())->keyed(actions: ['in-progress' => self::BUTTON, 'st-behandeling' => $old], statuses: self::STATUSES);

		$this->assertSame(self::BUTTON, $keyed['st-behandeling']);
	}//end testTheUuidKeyFollowsItsRole()
}//end class
