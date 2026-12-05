<?php

/**
 * Every case type a case of the Voorbeeldzaken example set runs on gets a
 * handling team from the set, so the ministry's staff hold the update right on
 * those cases (CaseTeamAccessListener projects the teams onto the case
 * schema). Without it the Mail sidebar's 'Koppelen aan' answered 403 on the
 * ministry's policy note.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Voorbeeldzaken set names a handling team for each case type its cases use.
 */
class VoorbeeldzakenCaseTypesHaveHandlingTeamsTest extends TestCase {

	private const SETS = __DIR__.'/../../../lib/Settings/example-sets/';

	/**
	 * The set and its fragments, decoded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function parts(): array {
		$files = array_merge([self::SETS.'voorbeeldzaken.json'], glob(self::SETS.'voorbeeldzaken.d/*.json'));
		return array_map(static fn (string $file): array => json_decode((string)file_get_contents($file), true), $files);
	}//end parts()

	/**
	 * The case type identifiers the ministry's own cases look up (the set file;
	 * fragment 10 holds cases of other organisations, handled elsewhere).
	 *
	 * @return array<int, string>
	 */
	private function usedCaseTypes(): array {
		$used = [];
		$set  = json_decode((string)file_get_contents(self::SETS.'voorbeeldzaken.json'), true);
		foreach ($set['objects'] as $object) {
			if (($object['schema'] ?? '') !== 'case') {
				continue;
			}

			$where = ($object['lookups']['caseType']['where'] ?? []);
			if (is_string($where['identifier'] ?? null) === true) {
				$used[$where['identifier']] = true;
			}
		}

		return array_keys($used);
	}//end usedCaseTypes()

	/**
	 * The case type identifiers a change appends a handling team to.
	 *
	 * @return array<int, string>
	 */
	private function teamedCaseTypes(): array {
		$teamed = [];
		foreach ($this->parts() as $part) {
			foreach (($part['changes'] ?? []) as $change) {
				if (($change['schema'] ?? '') === 'caseType' && isset($change['append']['handling.teams']) === true) {
					$teamed[(string)$change['where']['identifier']] = true;
				}
			}
		}

		return array_keys($teamed);
	}//end teamedCaseTypes()

	/**
	 * Each case type a case uses has a handling team.
	 *
	 * @return void
	 */
	public function testEveryUsedCaseTypeHasAHandlingTeam(): void {
		$used = $this->usedCaseTypes();
		self::assertContains('beleidsnota', $used);
		self::assertSame([], array_values(array_diff($used, $this->teamedCaseTypes())));
	}//end testEveryUsedCaseTypeHasAHandlingTeam()
}//end class
