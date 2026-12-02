<?php

/**
 * The Zuiddrecht set names the button at the current step of an omgevingsvergunning.
 *
 * Board Zaak draws "Stuur de ontbrekende stukken" at the step "In behandeling".
 * The set names that status by its role, and dossiq adds the uuid key on the
 * save of the case type; the test runs the shipped statuses through the same
 * keying, so a role the shipped case type does not model fails here.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-case-page-status-button/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Listener\Support\StatusActionKeys;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Listener\Support\StatusActionKeys
 */
class ZuiddrechtOmgevingsvergunningStatusActionsTest extends TestCase {

	/**
	 * The fragment that declares the button.
	 */
	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/70-omgevingsvergunning-status-actions.json';

	/**
	 * The shipped register.
	 */
	private const REGISTER = __DIR__.'/../../../lib/Settings/dossiq_register.json';

	/**
	 * The one change of the fragment.
	 *
	 * @return array<string, mixed> The change.
	 */
	private function change(): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true);
		$this->assertCount(1, $fragment['changes']);

		return $fragment['changes'][0];
	}//end change()

	/**
	 * The shipped statuses of the omgevingsvergunning case type, the slug standing in for the uuid.
	 *
	 * @return array<int, array<string, mixed>> The status rows.
	 */
	private function shippedStatuses(): array {
		$register = json_decode((string)file_get_contents(self::REGISTER), true);
		$rows = [];
		foreach ($register['components']['objects'] as $object) {
			$self = ($object['@self'] ?? []);
			if (($self['schema'] ?? '') === 'statusType' && ($object['caseType'] ?? '') === '@ref:omgevingsvergunning') {
				$rows[] = $object + ['id' => $self['slug']];
			}
		}

		return $rows;
	}//end shippedStatuses()

	/**
	 * The change sets the actions on the shipped omgevingsvergunning case type, in the portal's shape.
	 *
	 * @return void
	 */
	public function testTheCaseTypeDeclaresTheButtonInThePortalsShape(): void {
		$change = $this->change();

		$this->assertSame('caseType', $change['schema']);
		$this->assertSame(['identifier' => 'omgevingsvergunning'], $change['where']);
		$actions = $change['set']['portalStatusActions'];
		$this->assertSame(['in-progress'], array_keys($actions));
		$entry = $actions['in-progress'];
		$this->assertSame('Stuur de ontbrekende stukken', $entry['label']);
		$this->assertLessThanOrEqual(80, mb_strlen($entry['label']));
		$this->assertSame('task', $entry['kind']);
		// The kind of request vragenAanU projects, the task type the portal matches.
		$this->assertSame('aanvulling', $entry['target']);
	}//end testTheCaseTypeDeclaresTheButtonInThePortalsShape()

	/**
	 * The role names the shipped "In behandeling" status, so the save keys the button there.
	 *
	 * @return void
	 */
	public function testTheRoleKeysTheButtonAtInBehandeling(): void {
		$actions = $this->change()['set']['portalStatusActions'];

		$keyed = (new StatusActionKeys())->keyed(actions: $actions, statuses: $this->shippedStatuses());

		$this->assertArrayHasKey('omgevingsvergunning-in-behandeling', $keyed);
		$this->assertSame($actions['in-progress'], $keyed['omgevingsvergunning-in-behandeling']);
		$this->assertSame(['in-progress', 'omgevingsvergunning-in-behandeling'], array_keys($keyed));
	}//end testTheRoleKeysTheButtonAtInBehandeling()
}//end class
