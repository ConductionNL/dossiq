<?php

/**
 * The KvK cases that wait on the entrepreneur carry a paused statutory term.
 *
 * Board kvk/LpTeamLead counts "wacht op ondernemer 5, klok staat stil" over
 * deadlineInstance objects in status paused. Reads the shipped kvk set and the
 * case type packages.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-set/spec.md#requirement-the-kvk-set-pauses-the-terms-of-cases-waiting-on-the-entrepreneur
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The paused terms of the kvk set.
 */
class KvkWaitingTermsPausedTest extends TestCase {

	private const WAITING = ['HR-2026-0405', 'HR-2026-0410', 'HR-2026-0393', 'HR-2026-0392', 'HR-2026-0391'];

	/**
	 * The day offset of a `{{date:N}}` or `{{datetime:N hh:mm}}` placeholder.
	 *
	 * @param string $value The placeholder.
	 *
	 * @return int|null
	 */
	private function offset(string $value): ?int {
		if (preg_match(pattern: '/^\{\{date(?:time)?:(-?\d+)(?: \d\d:\d\d)?\}\}$/', subject: $value, matches: $match) !== 1) {
			return null;
		}

		return (int)$match[1];
	}//end offset()

	/**
	 * The processing term of each shipped case type, by identifier, in days.
	 *
	 * @return array<string, int>
	 */
	private function termDays(): array {
		$days = [];
		foreach (glob(pattern: __DIR__.'/../../../lib/Settings/packages/*/case-type.json') as $file) {
			$types = (json_decode(json: (string)file_get_contents(filename: $file), associative: true)['caseType'] ?? []);
			foreach ((isset($types['identifier']) === true ? [$types] : $types) as $type) {
				if (preg_match(pattern: '/^P(?:(\d+)W)?(?:(\d+)D)?$/', subject: (string)($type['processingDeadline'] ?? ''), matches: $match) === 1) {
					$days[(string)$type['identifier']] = ((int)($match[1] ?? 0) * 7) + (int)($match[2] ?? 0);
				}
			}
		}

		return $days;
	}//end termDays()

	/**
	 * Each waiting case has one paused statutory term ending at its start plus its case type's term.
	 *
	 * @return void
	 */
	public function testEachWaitingCaseHasOnePausedStatutoryTerm(): void {
		$set   = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/example-sets/kvk.json'), associative: true);
		$cases = [];
		$terms = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] === 'case') {
				$cases[$object['key']] = $object;
			}

			if ($object['schema'] === 'deadlineInstance') {
				$terms[] = $object;
			}
		}

		$days   = $this->termDays();
		$paused = [];
		foreach ($terms as $term) {
			$this->assertSame(expected: 1, actual: preg_match(pattern: '/^\{\{object:(.+)\.id\}\}$/', subject: (string)$term['data']['case'], matches: $match), message: $term['key']);
			$case = $cases[$match[1]];
			$this->assertSame(expected: 'statutory', actual: $term['data']['kind'], message: $term['key']);
			$this->assertSame(expected: 'paused', actual: $term['data']['status'], message: $term['key']);
			$type  = $case['lookups']['caseType']['where']['identifier'];
			$start = $this->offset(value: (string)$case['data']['startDate']);
			$this->assertSame(expected: $start, actual: $this->offset(value: (string)$term['data']['startDate']), message: $term['key'].' starts with its case');
			$this->assertSame(expected: $start + $days[$type], actual: $this->offset(value: (string)$term['data']['endDateCurrent']), message: $term['key'].' ends after the '.$type.' term');
			$this->assertSame(expected: $term['data']['endDateCalculated'], actual: $term['data']['endDateCurrent'], message: $term['key']);
			$this->assertNotNull(actual: $this->offset(value: (string)$term['data']['pauzeStartDatum']), message: $term['key']);
			$paused[] = $case['data']['identifier'];
		}

		sort($paused);
		$waiting = self::WAITING;
		sort($waiting);
		$this->assertSame(expected: $waiting, actual: $paused);
	}//end testEachWaitingCaseHasOnePausedStatutoryTerm()

	/**
	 * Each waiting case and its paused term say they wait on the applicant, since the pause started, so the
	 * team lead's "Termijnen in gevaar" offers "Rappel sturen" on HR-2026-0410 as board kvk/LpTeamLead draws.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-waiting-on-applicant/specs/example-set/spec.md
	 */
	public function testEachWaitingCaseWaitsOnTheApplicant(): void {
		$set     = json_decode(json: (string)file_get_contents(filename: __DIR__.'/../../../lib/Settings/example-sets/kvk.json'), associative: true);
		$waiting = [];
		foreach ($set['objects'] as $object) {
			if ($object['schema'] === 'case' && ($object['data']['pauseWaitingOn'] ?? '') !== '') {
				$this->assertSame(expected: 'applicant', actual: $object['data']['pauseWaitingOn'], message: $object['key']);
				$this->assertSame(expected: $object['data']['currentStatusEnteredAt'], actual: $object['data']['waitingSince'], message: $object['key']);
				$waiting[] = $object['data']['identifier'];
			}

			if ($object['schema'] === 'deadlineInstance' && ($object['data']['status'] ?? '') === 'paused') {
				$this->assertSame(expected: 'applicant', actual: $object['data']['pauseWaitingOn'] ?? '', message: $object['key']);
			}
		}

		sort($waiting);
		$expected = self::WAITING;
		sort($expected);
		$this->assertSame(expected: $expected, actual: $waiting);
	}//end testEachWaitingCaseWaitsOnTheApplicant()
}//end class
