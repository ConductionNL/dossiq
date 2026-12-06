<?php

/**
 * The team lead's own open cases in the Zuiddrecht example set.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/zuiddrecht-team-lead-cases/specs/zuiddrecht-example-set/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Four open cases assigned to Marieke, deadline consistent with the 56-day term.
 */
class ZuiddrechtTeamLeadOwnCasesTest extends TestCase {

	private const FRAGMENT = __DIR__.'/../../../lib/Settings/example-sets/zuiddrecht.d/74-team-lead-own-cases.json';

	/**
	 * The day offset of a `{{date:N}}` placeholder.
	 *
	 * @param string $value The placeholder.
	 *
	 * @return int
	 */
	private function offset(string $value): int {
		$this->assertMatchesRegularExpression(pattern: '/^\{\{date:-?\d+\}\}$/', string: $value);

		return (int)substr(string: $value, offset: 7, length: -2);
	}//end offset()

	/**
	 * Four open cases of the team lead, due today, tomorrow, in 3 and in 16 days.
	 *
	 * @return void
	 */
	public function testFourOpenCasesOfTheTeamLead(): void {
		$part = json_decode(json: (string)file_get_contents(filename: self::FRAGMENT), associative: true);
		$this->assertIsArray(actual: $part);

		$deadlines = [];
		foreach ($part['objects'] as $object) {
			$this->assertSame(expected: 'case', actual: $object['schema']);
			$this->assertSame(expected: '{{cast:mariekejansen.uid}}', actual: $object['data']['assignee']);
			$this->assertSame(expected: 'omgevingsvergunning', actual: $object['lookups']['caseType']['where']['identifier']);
			$this->assertNotContains(needle: $object['lookups']['status']['where']['name'], haystack: ['Afgehandeld']);
			$deadline = $this->offset(value: $object['data']['deadline']);
			$this->assertSame(expected: 56, actual: ($deadline - $this->offset(value: $object['data']['startDate'])));
			$deadlines[] = $deadline;
		}

		$this->assertSame(expected: [0, 1, 3, 16], actual: $deadlines);
	}//end testFourOpenCasesOfTheTeamLead()
}//end class
