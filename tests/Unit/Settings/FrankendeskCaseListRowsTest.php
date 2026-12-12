<?php

/**
 * The rows of board DqCases in Dossiq's La Frankendesk fragment, on the
 * generic werkplek-beheer case type package.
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
 *
 * @spec openspec/changes/frankendesk-case-list-rows/specs/example-set-case-data/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Service\CaseDefinition\ShippedPackageRules;
use PHPUnit\Framework\TestCase;

/**
 * The case list of La Frankendesk is seeded as the board draws it.
 */
class FrankendeskCaseListRowsTest extends TestCase {

	private const ROOT = __DIR__.'/../../../lib/Settings';

	/**
	 * The decoded JSON file.
	 *
	 * @param string $path Path under lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $path): array {
		$data = json_decode((string)file_get_contents(self::ROOT.'/'.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");

		return $data;
	}//end json()

	/**
	 * The cases of the fragment by case number.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function cases(): array {
		$cases = [];
		foreach ($this->json(path: 'example-sets/frankendesk.json')['objects'] as $object) {
			if ($object['schema'] === 'case') {
				$cases[$object['data']['identifier']] = $object;
			}
		}

		return $cases;
	}//end cases()

	/**
	 * Case types and their statuses from the packages the fragment needs.
	 *
	 * @return array{norms: array<string, string>, statuses: array<string, array<string, bool>>}
	 */
	private function caseTypes(): array {
		$norms    = [];
		$statuses = [];
		foreach (['organisatie-onboarding', 'werkplek-beheer'] as $package) {
			$document = $this->json(path: "packages/$package/case-type.json");
			$types    = array_is_list($document['caseType']) === true ? $document['caseType'] : [$document['caseType']];
			$byId     = [];
			foreach ($types as $type) {
				$norms[$type['identifier']] = $type['processingDeadline'];
				$byId[$type['id']]          = $type['identifier'];
			}

			foreach ($document['statusTypes'] as $status) {
				$statuses[$byId[$status['caseType']]][$status['name']['nl']] = $status['isFinal'];
			}
		}

		return ['norms' => $norms, 'statuses' => $statuses];
	}//end caseTypes()

	public function testThePackagePassesTheShippedPackageRules(): void {
		$dir   = self::ROOT.'/packages/werkplek-beheer';
		$files = [];
		foreach (['package.json', 'case-type.json'] as $name) {
			$files[$name] = (string)file_get_contents("$dir/$name");
		}

		$result = (new ShippedPackageRules())->check(['id' => 'werkplek-beheer', 'files' => $files]);

		$this->assertSame(expected: [], actual: $result['errors']);
		$this->assertTrue(condition: $result['valid']);
	}//end testThePackagePassesTheShippedPackageRules()

	public function testEveryCaseTypeStartsAtItsFirstStatusAndEndsClosed(): void {
		$document = $this->json(path: 'packages/werkplek-beheer/case-type.json');
		$this->assertCount(expectedCount: 5, haystack: $document['caseType']);
		foreach ($document['caseType'] as $type) {
			$own = array_values(array_filter($document['statusTypes'], static fn (array $s): bool => $s['caseType'] === $type['id']));
			usort($own, static fn (array $a, array $b): int => ($a['order'] <=> $b['order']));
			$this->assertSame(expected: $own[0]['id'], actual: $type['initialStatus'], message: $type['identifier']);
			$this->assertTrue(condition: end($own)['isFinal'], message: $type['identifier']);
			$this->assertSame(expected: 'closed', actual: end($own)['role'], message: $type['identifier']);
			$this->assertTrue(condition: $type['stepProgress'], message: $type['identifier']);
		}
	}//end testEveryCaseTypeStartsAtItsFirstStatusAndEndsClosed()

	/**
	 * The office works in English: every case type and status of both packages reads in Dutch and
	 * English, and no case of the set carries a Dutch case type name in its title.
	 *
	 * @return void
	 */
	public function testTheCaseTypesStatusesAndCasesReadInEnglish(): void {
		$dutch = [];
		foreach (['organisatie-onboarding', 'werkplek-beheer'] as $package) {
			$document = $this->json(path: "packages/$package/case-type.json");
			$types    = [$document['caseType']];
			if (array_is_list($document['caseType']) === true) {
				$types = $document['caseType'];
			}

			foreach ($types as $type) {
				foreach (['title', 'description'] as $field) {
					$this->assertSame(expected: ['nl', 'en'], actual: array_keys($type[$field]), message: $type['identifier'].' '.$field);
				}

				$dutch[] = $type['title']['nl'];
			}

			foreach ($document['statusTypes'] as $status) {
				foreach (['name', 'description'] as $field) {
					$this->assertSame(expected: ['nl', 'en'], actual: array_keys($status[$field]), message: $status['id'].' '.$field);
					$this->assertNotSame(expected: '', actual: trim($status[$field]['en']), message: $status['id'].' '.$field);
				}
			}
		}

		foreach ($this->json(path: 'example-sets/frankendesk.json')['objects'] as $object) {
			if ($object['schema'] !== 'case') {
				continue;
			}

			foreach ($dutch as $name) {
				$this->assertStringNotContainsStringIgnoringCase(needle: $name, haystack: $object['data']['title'], message: $object['key']);
			}
		}
	}//end testTheCaseTypesStatusesAndCasesReadInEnglish()

	public function testEveryCaseLooksUpAStatusItsCaseTypeHas(): void {
		$types = $this->caseTypes();
		foreach ($this->cases() as $number => $case) {
			$identifier = $case['lookups']['caseType']['where']['identifier'];
			$this->assertArrayHasKey(key: $identifier, array: $types['norms'], message: $number);
			foreach ($case['lookups'] as $name => $lookup) {
				if (str_starts_with($name, 'status-') === true) {
					$this->assertArrayHasKey(key: $lookup['where']['name'], array: $types['statuses'][$identifier], message: "$number $name");
				}
			}
		}
	}//end testEveryCaseLooksUpAStatusItsCaseTypeHas()

	public function testInesHasFiveOpenCasesOneDueTodayAndOneWaiting(): void {
		$types   = $this->caseTypes();
		$fragment = $this->json(path: 'example-sets/frankendesk.json');
		$waiting = [];
		foreach ($fragment['changes'] ?? [] as $change) {
			if (($change['set']['waitingOnApplicant'] ?? false) === true) {
				$waiting[] = $change['object'];
			}
		}

		$open    = [];
		$dueToday = [];
		$waitingNumbers = [];
		foreach ($this->cases() as $number => $case) {
			$data   = $case['data'];
			$status = $case['lookups']['status-'.substr($data['status'], strlen('{{lookup:status-'), -2)]['where']['name'];
			$final  = $types['statuses'][$case['lookups']['caseType']['where']['identifier']][$status];
			if (($data['assignee'] ?? '') !== '{{cast:ines.uid}}' || $final === true) {
				continue;
			}

			$open[] = $number;
			$this->assertMatchesRegularExpression(pattern: '/^\{\{date:(-?\d+)\}\}$/', string: $data['startDate']);
			$start = (int)substr($data['startDate'], 7, -2);
			$norm  = new DateInterval($types['norms'][$case['lookups']['caseType']['where']['identifier']]);
			$today = new DateTimeImmutable('2026-12-01');
			if ($today->modify("$start days")->add($norm) == $today) {
				$dueToday[] = $number;
			}

			if (in_array($case['key'], $waiting, true) === true) {
				$waitingNumbers[] = $number;
			}
		}

		sort($open);
		$this->assertSame(expected: ['2026-0377', '2026-0398', '2026-0401', '2026-0405', '2026-0412'], actual: $open);
		$this->assertSame(expected: ['2026-0398'], actual: $dueToday);
		$this->assertSame(expected: ['2026-0405'], actual: $waitingNumbers);
	}//end testInesHasFiveOpenCasesOneDueTodayAndOneWaiting()

	public function testTheWaitingCaseHasAnOpenRequest(): void {
		$requests = array_values(array_filter(
			$this->json(path: 'example-sets/frankendesk.json')['objects'],
			static fn (array $o): bool => $o['schema'] === 'aanvullingsverzoek'
		));
		$this->assertCount(expectedCount: 1, haystack: $requests);
		$this->assertSame(expected: '{{object:fd-werkplek-mobilidade.id}}', actual: $requests[0]['data']['case']);
		$this->assertSame(expected: 'open', actual: $requests[0]['data']['state']);
	}//end testTheWaitingCaseHasAnOpenRequest()

	/**
	 * Every handler of a case in the set is in dossiq-medewerkers, the group the
	 * dossiq register admits; without it the handler reads the case but not its
	 * case type or status (seen live: ids in the list's Type and Status columns).
	 *
	 * @return void
	 */
	public function testEveryHandlerMayReadTheCaseTypes(): void {
		$members = [];
		foreach ($this->json(path: 'example-sets/frankendesk.json')['groups'] ?? [] as $group) {
			$members[$group['group']] = $group['members'];
		}

		foreach ($this->cases() as $number => $case) {
			$assignee = (string) ($case['data']['assignee'] ?? '');
			if (preg_match(pattern: '/^\{\{cast:([a-z]+)\./', subject: $assignee, matches: $match) === 1) {
				$assignee = $match[1];
			}

			if ($assignee === '') {
				continue;
			}

			$this->assertContains(needle: $assignee, haystack: ($members['dossiq-medewerkers'] ?? []), message: "$number: handler $assignee");
		}
	}//end testEveryHandlerMayReadTheCaseTypes()

	/**
	 * Ines's My views pins the two default views board Sidebar draws there, in the board's order.
	 *
	 * @return void
	 */
	public function testInesPinsTheBoardsTwoViews(): void {
		$set   = $this->json(path: 'example-sets/frankendesk.json');
		$menu  = null;
		$slugs = [];
		foreach ($set['userPreferences'] ?? [] as $preference) {
			if ($preference['key'] === 'pref_cn_saved_view_menu') {
				$this->assertSame(expected: '{{cast:ines.uid}}', actual: $preference['user']);
				$menu = json_decode($preference['value'], true);
			}
		}

		$overlay = [];
		foreach ($set['appConfig'] as $config) {
			if ($config['key'] === 'menu_overlay') {
				$overlay = json_decode($config['value'], true);
			}
		}

		foreach ($overlay['pages'][0]['configAppend']['defaultSavedViews'] ?? [] as $view) {
			$slugs[] = 'default:'.$view['slug'];
		}

		$this->assertSame(
			expected: [
				['id' => 'default:onboardings-this-month', 'page' => 'Cases', 'name' => 'Onboardings deze maand'],
				['id' => 'default:awaiting-organisation', 'page' => 'Cases', 'name' => 'Wacht op de organisatie'],
			],
			actual: $menu
		);
		foreach ($menu as $entry) {
			$this->assertContains(needle: $entry['id'], haystack: $slugs);
		}
	}//end testInesPinsTheBoardsTwoViews()
}//end class
