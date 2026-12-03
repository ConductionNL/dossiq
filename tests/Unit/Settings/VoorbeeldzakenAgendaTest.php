<?php

/**
 * Today's agenda in dossiq's part of the Voorbeeldzaken example set: the
 * appointments that fill the calendar widgets of the ministry's start pages.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The ministry's start pages show an agenda next to the work, as the rijkshuisstijl boards draw it.
 */
class VoorbeeldzakenAgendaTest extends TestCase {

	/**
	 * The voorbeeldzaken fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$data = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/voorbeeldzaken.json'), true);
		$this->assertIsArray(actual: $data, message: 'voorbeeldzaken.json must parse');

		return $data;
	}//end set()

	/**
	 * The start times of today's appointments of one cast member, in file order.
	 *
	 * @param string $castKey The cast key, such as femke.
	 *
	 * @return array<int, string>
	 */
	private function today(string $castKey): array {
		$rows = array_filter(
			$this->set()['appointments'],
			static fn (array $row): bool => $row['data']['owner'] === '{{cast:'.$castKey.'.uid}}'
				&& str_starts_with($row['data']['start'], '{{datetime:0 ')
		);

		return array_values(array_map(static fn (array $row): string => $row['data']['start'], $rows));
	}//end today()

	/**
	 * Femke and Wouter (start page Vandaag) have four appointments today, like LpToday; Hans (start page Mijn team) has LpTeamLead's five.
	 *
	 * @return void
	 */
	public function testTheStartPageOwnersHaveAFullDay(): void {
		$this->assertSame(
			expected: ['{{datetime:0 09:30}}', '{{datetime:0 11:00}}', '{{datetime:0 13:30}}', '{{datetime:0 16:00}}'],
			actual: $this->today(castKey: 'femke')
		);
		$this->assertSame(
			expected: ['{{datetime:0 09:00}}', '{{datetime:0 11:00}}', '{{datetime:0 13:30}}', '{{datetime:0 15:00}}', '{{datetime:0 16:30}}'],
			actual: $this->today(castKey: 'hans')
		);
		$this->assertSame(
			expected: ['{{datetime:0 09:30}}', '{{datetime:0 11:00}}', '{{datetime:0 14:00}}', '{{datetime:0 16:00}}'],
			actual: $this->today(castKey: 'wouter')
		);
	}//end testTheStartPageOwnersHaveAFullDay()

	/**
	 * Every appointment is on a case of the set, ends after it starts on the same day, and has a unique key.
	 *
	 * @return void
	 */
	public function testEveryAppointmentIsOnACaseOfTheSet(): void {
		$set   = $this->set();
		$cases = array_column(array_filter($set['objects'], static fn (array $row): bool => ($row['schema'] ?? '') === 'case'), 'key');
		$keys  = array_column($set['appointments'], 'key');
		$this->assertSame(expected: count($keys), actual: count(array_unique($keys)), message: 'appointment keys are unique');

		foreach ($set['appointments'] as $row) {
			$data = $row['data'];
			$this->assertMatchesRegularExpression(pattern: '/^\{\{object:(.+)\.id\}\}$/', string: $data['object']);
			$key = preg_replace('/^\{\{object:(.+)\.id\}\}$/', '$1', $data['object']);
			$this->assertContains(needle: $key, haystack: $cases, message: $row['key'].' is on a case of the set');

			$pattern = '/^\{\{datetime:(-?\d+) (\d\d:\d\d)\}\}$/';
			$this->assertSame(expected: 1, actual: preg_match($pattern, $data['start'], $start), message: $row['key'].' start');
			$this->assertSame(expected: 1, actual: preg_match($pattern, $data['end'], $end), message: $row['key'].' end');
			$this->assertSame(expected: $start[1], actual: $end[1], message: $row['key'].' ends on the day it starts');
			$this->assertTrue(condition: strcmp($start[2], $end[2]) < 0, message: $row['key'].' ends after it starts');
		}
	}//end testEveryAppointmentIsOnACaseOfTheSet()

	/**
	 * Owners and attendees are ministry staff of the cast, whose accounts the set adopts.
	 *
	 * @return void
	 */
	public function testOwnersAndAttendeesAreMinistryStaff(): void {
		$staff = implode('|', ['femke', 'daan', 'yasmin', 'wouter', 'lieke', 'hans', 'annemiek', 'sophie']);
		foreach ($this->set()['appointments'] as $row) {
			$owner = $row['data']['owner'];
			$this->assertMatchesRegularExpression(pattern: '/^\{\{cast:('.$staff.')\.uid\}\}$/', string: $owner, message: $row['key']);
			foreach ($row['data']['attendees'] as $attendee) {
				$email = $attendee['email'];
				$this->assertMatchesRegularExpression(pattern: '/^\{\{cast:('.$staff.')\.email\}\}$/', string: $email, message: $row['key']);
				$this->assertNotSame(expected: $owner, actual: str_replace('.email', '.uid', $email), message: $row['key'].' owner is not an attendee');
			}
		}
	}//end testOwnersAndAttendeesAreMinistryStaff()
	/**
	 * Seven paraaf tasks wait on Hans, each on a case of the set, as LpTeamLead's "7 parafen op mij" and "Te paraferen" draw it.
	 *
	 * @return void
	 */
	public function testSevenParafenWaitOnTheHeadOfDepartment(): void {
		$set   = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/voorbeeldzaken.json'), true);
		$cases = [];
		foreach ($set['objects'] as $row) {
			if ($row['schema'] === 'case') {
				$cases[] = '{{object:'.$row['key'].'.id}}';
			}
		}

		$onHans = array_values(array_filter($set['tasks'], static fn (array $row): bool => $row['data']['assignee'] === '{{cast:hans.uid}}'));
		$this->assertCount(expectedCount: 7, haystack: $onHans);
		foreach ($onHans as $task) {
			$this->assertStringStartsWith(prefix: 'Paraaf', string: $task['data']['title'], message: $task['key']);
			$this->assertContains(needle: $task['data']['objectUuid'], haystack: $cases, message: $task['key']);
			$this->assertSame(expected: 'active', actual: $task['data']['state'], message: $task['key']);
			// The loader refuses a createdAt after the install moment, so none is set later than yesterday.
			$this->assertStringNotContainsString(needle: '{{datetime:0 ', haystack: $task['data']['createdAt'], message: $task['key']);
		}
	}//end testSevenParafenWaitOnTheHeadOfDepartment()
}//end class
