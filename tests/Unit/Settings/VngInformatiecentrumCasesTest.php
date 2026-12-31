<?php

/**
 * Example data for boards vng/DqCase and vng/LpToday: the vng example set holds
 * the case type "Vraag Informatiecentrum" with its six steps, the six questions
 * of the cluster's werkvoorraad as cases, and Z-2026-04817 as the board draws it.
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
 * @spec exclude example-set data integrity; no requirement covers the demo set
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The case data of the vng example set.
 */
class VngInformatiecentrumCasesTest extends TestCase {

	private const CASE_TYPE_REF = '{{object:zaaktype-vraag-informatiecentrum.id}}';

	private const BOARD_CASE_REF = '{{object:vraag-leges-omgevingswet.id}}';

	/**
	 * The set as a decoded array.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$set = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/vng.json'), true);
		$this->assertIsArray(actual: $set);
		return $set;
	}//end set()

	/**
	 * The objects of one schema, in file order.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		return array_values(array_filter($this->set()['objects'], static fn (array $o): bool => $o['schema'] === $schema));
	}//end objectsOf()

	/**
	 * The objects of the set keyed by their key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function byKey(): array {
		return array_column($this->set()['objects'], null, 'key');
	}//end byKey()

	/**
	 * The case type has the six steps of board DqCase, in order, with only the last final.
	 *
	 * @return void
	 */
	public function testTheCaseTypeHasTheSixStepsOfTheBoard(): void {
		$types = $this->objectsOf(schema: 'caseType');
		$this->assertCount(expectedCount: 1, haystack: $types);
		$this->assertSame(expected: 'Vraag Informatiecentrum', actual: $types[0]['data']['title']);
		$this->assertSame(expected: 'vraag-informatiecentrum', actual: $types[0]['data']['identifier']);

		$steps = $this->objectsOf(schema: 'statusType');
		foreach ($steps as $step) {
			$this->assertSame(expected: self::CASE_TYPE_REF, actual: $step['data']['caseType']);
		}

		$this->assertSame(
			expected: ['Ontvangen', 'Toegewezen', 'Aanvulling gevraagd', 'In behandeling', 'Collegiale toets', 'Beantwoord'],
			actual: array_map(static fn (array $o): string => $o['data']['name'], $steps)
		);
		$this->assertSame(expected: [1, 2, 3, 4, 5, 6], actual: array_map(static fn (array $o): int => $o['data']['order'], $steps));
		$this->assertSame(
			expected: [false, false, false, false, false, true],
			actual: array_map(static fn (array $o): bool => $o['data']['isFinal'], $steps)
		);
	}//end testTheCaseTypeHasTheSixStepsOfTheBoard()

	/**
	 * The six questions of board LpToday are cases of that type, each referring to statuses and a municipality of the set.
	 *
	 * @return void
	 */
	public function testTheQuestionsOfTheBoardAreCases(): void {
		$keys  = $this->byKey();
		$cases = $this->objectsOf(schema: 'case');

		$this->assertSame(
			expected: ['Z-2026-04817', 'Z-2026-04602', 'Z-2026-04790', 'Z-2026-04911', 'Z-2026-04655', 'Z-2026-04702'],
			actual: array_map(static fn (array $o): string => $o['data']['identifier'], $cases)
		);

		foreach ($cases as $case) {
			$data = $case['data'];
			$this->assertSame(expected: self::CASE_TYPE_REF, actual: $data['caseType']);
			$this->assertArrayNotHasKey(key: 'deadline', array: $data, message: 'The deadline is computed from startDate.');
			$this->assertSame(expected: ['statusHistory'], actual: $case['jsonFields']);
			$this->assertSame(expected: $data['status'], actual: end($data['statusHistory'])['status']);
			foreach ($data['statusHistory'] as $entry) {
				$this->assertArrayHasKey(key: $this->keyOf(ref: $entry['status']), array: $keys);
				$this->assertSame(expected: 'statusType', actual: $keys[$this->keyOf(ref: $entry['status'])]['schema']);
			}

			$this->assertSame(expected: 'unregisteredOrganisation', actual: $keys[$this->keyOf(ref: $data['requester'])]['schema']);
		}
	}//end testTheQuestionsOfTheBoardAreCases()

	/**
	 * Z-2026-04817 is In behandeling for Berkelrode, asked by Noor van Dijk, handled by Sanne Willems.
	 *
	 * @return void
	 */
	public function testTheBoardCaseIsInBehandelingForBerkelrode(): void {
		$keys = $this->byKey();
		$data = $keys['vraag-leges-omgevingswet']['data'];

		$this->assertSame(expected: 'Vraag over leges onder de Omgevingswet', actual: $data['title']);
		$this->assertSame(expected: '{{object:status-vraag-in-behandeling.id}}', actual: $data['status']);
		$this->assertSame(expected: '{{object:gemeente-berkelrode.id}}', actual: $data['requester']);
		$this->assertSame(expected: 'Gemeente Berkelrode', actual: $data['initiatorDisplayName']);
		$this->assertSame(expected: 'sanne.willems', actual: $data['assignee']);
		$this->assertStringContainsString(needle: 'legesverordening 2027', haystack: $data['description']);
		// The term restarts with today's supplement: a four-week term from the install day.
		$this->assertSame(expected: '{{date:0}}', actual: $data['startDate']);
		$this->assertSame(expected: 'P4W', actual: $keys['zaaktype-vraag-informatiecentrum']['data']['processingDeadline']);

		$roles = [];
		foreach ($this->objectsOf(schema: 'role') as $role) {
			if ($role['data']['case'] === self::BOARD_CASE_REF) {
				$roles[$keys[$this->keyOf(ref: $role['data']['roleType'])]['data']['name']] = $role['data']['name'];
			}
		}

		$this->assertSame(
			expected: ['Vraagsteller' => 'Noor van Dijk', 'Behandelaar' => 'Sanne Willems', 'Collegiale toets' => 'Marijke de Boer'],
			actual: $roles
		);
	}//end testTheBoardCaseIsInBehandelingForBerkelrode()

	/**
	 * The board case carries today's supplement and the draft answer.
	 *
	 * @return void
	 */
	public function testTheBoardCaseHasTheSupplementAndTheDraftAnswer(): void {
		$keys    = $this->byKey();
		$request = $this->objectsOf(schema: 'aanvullingsverzoek');
		$this->assertCount(expectedCount: 1, haystack: $request);
		$this->assertSame(expected: self::BOARD_CASE_REF, actual: $request[0]['data']['case']);
		$this->assertSame(expected: 'answered', actual: $request[0]['data']['state']);

		$documents = [];
		foreach ($this->objectsOf(schema: 'zaakinformatieobject') as $link) {
			$this->assertSame(expected: self::BOARD_CASE_REF, actual: $link['data']['case']);
			$document    = $keys[$this->keyOf(ref: $link['data']['informatieobject'])]['data'];
			$documents[] = $document['title'].' ('.$document['status'].')';
		}

		$this->assertSame(
			expected: [
				'Conceptlegesverordening 2027 Berkelrode, hoofdstuk 2 (final)',
				'Raadsvoorstel legesverordening 2027 (concept) (final)',
				'Antwoord aan gemeente Berkelrode (concept) (draft)',
			],
			actual: $documents
		);
	}//end testTheBoardCaseHasTheSupplementAndTheDraftAnswer()

	/**
	 * Every {{object:...}} reference in the set names an object of the set.
	 *
	 * @return void
	 */
	public function testEveryObjectReferenceResolvesInsideTheSet(): void {
		$keys = $this->byKey();
		preg_match_all('/\{\{object:([^.}]+)\.id\}\}/', (string)json_encode($this->set()), $matches);
		$this->assertNotEmpty(actual: $matches[1]);
		foreach (array_unique($matches[1]) as $key) {
			$this->assertArrayHasKey(key: $key, array: $keys);
		}
	}//end testEveryObjectReferenceResolvesInsideTheSet()

	/**
	 * The object key a {{object:<key>.id}} reference names.
	 *
	 * @param string $ref The reference.
	 *
	 * @return string The key.
	 */
	private function keyOf(string $ref): string {
		$this->assertMatchesRegularExpression(pattern: '/^\{\{object:[^.}]+\.id\}\}$/', string: $ref);
		return substr($ref, strlen('{{object:'), -strlen('.id}}'));
	}//end keyOf()
}//end class
