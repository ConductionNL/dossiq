<?php
/**
 * Example data for the Zuiddrecht movie: a College-besluit walks from Voorstel opstellen to Besluit genomen.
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
 * The paraaf goes to the managers, the decision to the college, and the decision closes the case.
 */
class ZuiddrechtCollegeBesluitPathTest extends TestCase {

	private const FOLDER = __DIR__.'/../../../lib/Settings';

	private const CASE_TYPE = 'b77b9918-c244-5f7e-9de2-6ea34e931fcd';

	private const VOORSTEL = 'ec39b5a0-6c03-5015-bebb-7dd55e10317b';

	private const PARAFERING = '4e78b56b-70d5-5314-b959-d9f0d9279636';

	private const VERGADERING = '522f28c3-005f-510c-9524-8cf548650725';

	private const BESLUIT = 'e7da32f4-314d-5e9f-a0c4-6319a784b245';

	/**
	 * The fragment's changes by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function changes(): array {
		$fragment = json_decode((string)file_get_contents(self::FOLDER.'/example-sets/zuiddrecht.d/73-college-besluit-path.json'), true);

		return array_column($fragment['changes'], null, 'key');
	}//end changes()

	/**
	 * The transitions the fragment writes onto the College-besluit flow, by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function transitions(): array {
		$text = self::changes()['college-besluit-demo-path']['set']['transitions'];

		return array_column(json_decode($text, true), null, 'id');
	}//end transitions()

	/**
	 * Every change is optional and finds what the besluitvorming package ships.
	 *
	 * @return void
	 */
	public function testTheChangesFindWhatThePackageShips(): void {
		$changes = self::changes();
		$package = json_decode((string)file_get_contents(self::FOLDER.'/packages/besluitvorming/case-type.json'), true);
		$flow    = json_decode((string)file_get_contents(self::FOLDER.'/packages/besluitvorming/flows/bvw-college-besluit.json'), true);
		$this->assertCount(expectedCount: 3, haystack: $changes);
		foreach ($changes as $key => $change) {
			$this->assertTrue(condition: $change['optional'], message: $key);
		}

		$this->assertSame(expected: $package['caseType'][0]['identifier'], actual: $changes['college-besluit-handling-teams']['where']['identifier']);
		$status = array_column($package['statusTypes'], null, 'id')[self::BESLUIT];
		$this->assertSame(expected: ['name' => $status['name'], 'caseType' => self::CASE_TYPE], actual: $changes['college-besluit-decision-closes-the-case']['where']);
		$this->assertSame(expected: ['title' => $flow['title'], 'caseType' => self::CASE_TYPE], actual: $changes['college-besluit-demo-path']['where']);
	}//end testTheChangesFindWhatThePackageShips()

	/**
	 * The package's own transitions stay, so the longer road still works.
	 *
	 * @return void
	 */
	public function testThePackagesTransitionsStay(): void {
		$flow = json_decode((string)file_get_contents(self::FOLDER.'/packages/besluitvorming/flows/bvw-college-besluit.json'), true);
		$ids  = array_column(json_decode($flow['transitions'], true), 'id');
		$this->assertSame(expected: [], actual: array_values(array_diff($ids, array_keys(self::transitions()))));
	}//end testThePackagesTransitionsStay()

	/**
	 * Lars offers it for initialling, a manager initials it, the college decides.
	 *
	 * @return void
	 */
	public function testTheWalkGoesThroughTheParaafAndTheCollege(): void {
		$walk = [];
		foreach (self::transitions() as $transition) {
			$walk[$transition['fromStatus'].'>'.$transition['toStatus']] = $transition;
		}

		$offer = $walk[self::VOORSTEL.'>'.self::PARAFERING];
		$this->assertSame(expected: 'Ter parafering aanbieden', actual: $offer['label']['nl']);
		$this->assertSame(expected: [], actual: $offer['guards']);

		$complete = $walk[self::PARAFERING.'>68ab762b-d585-537a-90c2-09cb8677c5e3'];
		$this->assertSame(expected: [['type' => 'roleGuard', 'allowedRoles' => ['leidinggevenden']]], actual: $complete['guards'], message: 'no road leaves Parafering without a paraaf');

		$initial = $walk[self::PARAFERING.'>'.self::VERGADERING];
		$this->assertSame(expected: [['type' => 'roleGuard', 'allowedRoles' => ['leidinggevenden']]], actual: $initial['guards']);

		$decide = $walk[self::VERGADERING.'>'.self::BESLUIT];
		$this->assertSame(expected: [['type' => 'roleGuard', 'allowedRoles' => ['zuiddrecht-college']]], actual: $decide['guards']);
		$this->assertSame(expected: 'decision', actual: $decide['automaticActions'][0]['schema']);
		$this->assertSame(expected: '{{id}}', actual: $decide['automaticActions'][0]['fields']['case']);
	}//end testTheWalkGoesThroughTheParaafAndTheCollege()

	/**
	 * The next actor hears about the case in the bell: the managers when it is offered, the college when it is on the agenda.
	 *
	 * @return void
	 */
	public function testTheNextActorIsNotified(): void {
		$walk = [];
		foreach (self::transitions() as $transition) {
			$walk[$transition['fromStatus'].'>'.$transition['toStatus']] = $transition;
		}

		$offer = $walk[self::VOORSTEL.'>'.self::PARAFERING]['automaticActions'];
		$this->assertSame(expected: 'notify', actual: $offer[0]['type']);
		$this->assertSame(expected: 'leidinggevenden', actual: $offer[0]['userId']);
		$this->assertStringContainsString(needle: '{{ title }}', haystack: $offer[0]['message']);

		$agenda = $walk[self::PARAFERING.'>'.self::VERGADERING]['automaticActions'];
		$this->assertSame(expected: 'notify', actual: $agenda[0]['type']);
		$this->assertSame(expected: 'zuiddrecht-college', actual: $agenda[0]['userId']);
	}//end testTheNextActorIsNotified()

	/**
	 * The set loader would fill a double-brace placeholder in the change; the object-write ones are escaped.
	 *
	 * @return void
	 */
	public function testNoPlaceholderIsLeftForTheSetLoader(): void {
		$raw = (string)file_get_contents(self::FOLDER.'/example-sets/zuiddrecht.d/73-college-besluit-path.json');
		$this->assertStringNotContainsString(needle: '{{', haystack: $raw);
	}//end testNoPlaceholderIsLeftForTheSetLoader()

	/**
	 * The decision closes the case, and the managers and the college read it.
	 *
	 * @return void
	 */
	public function testTheDecisionClosesTheCaseAndTheActorsReadIt(): void {
		$changes = self::changes();
		$this->assertSame(expected: ['isFinal' => true], actual: $changes['college-besluit-decision-closes-the-case']['set']);
		$this->assertSame(expected: ['handling.teams' => ['leidinggevenden', 'zuiddrecht-college']], actual: $changes['college-besluit-handling-teams']['set']);

		$set    = json_decode((string)file_get_contents(self::FOLDER.'/example-sets/zuiddrecht.json'), true);
		$groups = array_column($set['groups'], null, 'group');
		$this->assertSame(expected: ['marleen', 'anouk'], actual: $groups['leidinggevenden']['members']);
		$this->assertContains(needle: 'karinverbeek', haystack: $groups['dossiq-medewerkers']['members']);
	}//end testTheDecisionClosesTheCaseAndTheActorsReadIt()
}//end class
