<?php

/**
 * A case the Zuiddrecht set writes declares the deadline its case type gives it.
 *
 * The case schema computes `deadline` as `startDate` plus the case type's
 * `processingDeadline`. Since OpenRegister's reference read admits the
 * shipped case types (openregister#11521), that calculation runs on the set's
 * cases too, so a declared deadline that disagrees with its case type is
 * replaced on save and the install reports "Written but not kept".
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec openspec/specs/example-set/spec.md
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Declared deadline minus declared start date equals the case type's processing term.
 */
#[CoversNothing]
class ZuiddrechtDeadlinesFollowTheCaseTypeTest extends TestCase {

	/**
	 * The processing term of each shipped case type, by identifier, in days.
	 *
	 * @return array<string, int>
	 */
	private function termDays(): array {
		$days  = [];
		$files = glob(pattern: __DIR__.'/../../../lib/Settings/packages/*/case-type.json');
		foreach ($files as $file) {
			$type = (json_decode(json: (string)file_get_contents(filename: $file), associative: true)['caseType'] ?? []);
			$term = (string)($type['processingDeadline'] ?? '');
			if (isset($type['identifier']) === false
				|| preg_match(pattern: '/^P(?:(\d+)W)?(?:(\d+)D)?$/', subject: $term, matches: $match) !== 1
				|| $term === 'P'
			) {
				continue;
			}

			$days[$type['identifier']] = ((int)($match[1] ?? 0) * 7) + (int)($match[2] ?? 0);
		}

		return $days;
	}//end termDays()

	/**
	 * The day offset of a `{{date:N}}` placeholder.
	 *
	 * @param string $value The placeholder.
	 *
	 * @return int|null
	 */
	private function offset(string $value): ?int {
		if (preg_match(pattern: '/^\{\{date:(-?\d+)\}\}$/', subject: $value, matches: $match) !== 1) {
			return null;
		}

		return (int)$match[1];
	}//end offset()

	/**
	 * Every case whose case type declares a processing term declares that term as its deadline.
	 *
	 * @return void
	 */
	public function testADeclaredDeadlineIsTheStartPlusTheCaseTypesTerm(): void {
		$set     = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.json'), associative: true);
		$terms   = $this->termDays();
		$checked = [];
		foreach ($set['objects'] as $object) {
			$type = ($object['lookups']['caseType']['where']['identifier'] ?? null);
			if ($object['schema'] !== 'case' || isset($terms[$type], $object['data']['deadline'], $object['data']['startDate']) === false) {
				continue;
			}

			$start    = $this->offset(value: (string)$object['data']['startDate']);
			$deadline = $this->offset(value: (string)$object['data']['deadline']);
			$this->assertNotNull(actual: $start, message: $object['key'].' start date is a day placeholder');
			$this->assertNotNull(actual: $deadline, message: $object['key'].' deadline is a day placeholder');
			$this->assertSame(
				expected: $terms[$type],
				actual: ($deadline - $start),
				message: $object['key'].': the '.$type.' term is '.$terms[$type].' days from the start date'
			);
			$checked[] = $object['key'];
		}

		$this->assertContains(needle: 'jeugdwet-gezin-oosthaven', haystack: $checked);
	}//end testADeclaredDeadlineIsTheStartPlusTheCaseTypesTerm()
}//end class
