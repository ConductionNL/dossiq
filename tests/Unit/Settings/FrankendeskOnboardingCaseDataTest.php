<?php

/**
 * Example data for board DqCase of La Frankendesk: the onboarding case
 * 2026-0412 carries its people, its four documents, its intake checklist
 * (four of six points done) and the note on the Keycloak coupling.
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
 * The case data of the La Frankendesk fragment.
 */
class FrankendeskOnboardingCaseDataTest extends TestCase {

	private const CASE_REF = '{{object:fd-onboarding-freiburg.id}}';

	/**
	 * The fragment as a decoded array.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		return json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/frankendesk.json'), true);
	}//end set()

	/**
	 * The fragment's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		return array_values(array_filter($this->set()['objects'], static fn (array $o): bool => $o['schema'] === $schema));
	}//end objectsOf()

	/**
	 * The three people of the board, each in the role the case type ships.
	 *
	 * @return void
	 */
	public function testTheCaseHasItsThreePeople(): void {
		$roles = [];
		foreach ($this->objectsOf(schema: 'role') as $role) {
			$this->assertSame(expected: self::CASE_REF, actual: $role['data']['case']);
			$this->assertNotSame(expected: '', actual: $role['data']['participant']);
			$roles[$role['lookups']['roleType']['where']['name']] = $role['data']['name'];
		}

		$this->assertSame(
			expected: [
				'Aanvrager'   => '{{cast:mathilde.displayName}}',
				'Behandelaar' => '{{cast:ines.displayName}}',
				'Techniek'    => '{{cast:jonas.displayName}}',
			],
			actual: $roles
		);
	}//end testTheCaseHasItsThreePeople()

	/**
	 * Four documents, each joined to the case and with a file in the fragment's folder.
	 *
	 * @return void
	 */
	public function testTheCaseHasItsFourDocumentsWithTheirFiles(): void {
		$documents = $this->objectsOf(schema: 'informatieobject');
		$this->assertCount(expectedCount: 4, haystack: $documents);

		$joined = array_map(static fn (array $o): string => $o['data']['informatieobject'], $this->objectsOf(schema: 'zaakinformatieobject'));
		foreach ($documents as $document) {
			$this->assertContains(needle: '{{object:'.$document['key'].'.id}}', haystack: $joined);
			$path = __DIR__.'/../../../lib/Settings/example-sets/'.$document['files'][0]['path'];
			$this->assertFileExists(filename: $path);
			$this->assertSame(expected: basename($path), actual: $document['data']['fileName']);
		}

		$types = array_map(static fn (array $o): string => $o['data']['informatieobjecttype'], $documents);
		$this->assertSame(expected: ['Aanvraag', 'Overeenkomst', 'Plan', 'Bijlage'], actual: $types);
	}//end testTheCaseHasItsFourDocumentsWithTheirFiles()

	/**
	 * The intake task on the case: six points, four of them done.
	 *
	 * @return void
	 */
	public function testTheIntakeChecklistIsFourOfSixDone(): void {
		$tasks = array_column($this->set()['tasks'], null, 'key');
		$this->assertArrayHasKey(key: 'fd-freiburg-intake', array: $tasks);

		$data = $tasks['fd-freiburg-intake']['data'];
		$this->assertSame(expected: self::CASE_REF, actual: $data['objectUuid']);
		$this->assertSame(expected: '{{cast:ines.uid}}', actual: $data['assignee']);
		$this->assertCount(expectedCount: 6, haystack: $data['checklist']);
		$this->assertCount(expectedCount: 4, haystack: array_filter(array_column($data['checklist'], 'checked')));
	}//end testTheIntakeChecklistIsFourOfSixDone()

	/**
	 * Inês's note on the Keycloak coupling, left yesterday at 16:40.
	 *
	 * @return void
	 */
	public function testInesLeftTheKeycloakNote(): void {
		$notes = array_column($this->set()['notes'], null, 'key');
		$data  = $notes['ines-noteert-keycloak-freiburg']['data'];
		$this->assertSame(expected: self::CASE_REF, actual: $data['objectUuid']);
		$this->assertSame(expected: '{{cast:ines.uid}}', actual: $data['user']);
		$this->assertSame(expected: '{{datetime:-1 16:40}}', actual: $data['createdAt']);
		$this->assertStringContainsString(needle: 'Keycloak-realm', haystack: $data['message']);
	}//end testInesLeftTheKeycloakNote()
}//end class
