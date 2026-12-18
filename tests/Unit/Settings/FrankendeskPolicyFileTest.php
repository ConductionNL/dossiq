<?php

/**
 * The policy file of the La Frankendesk movie 'working from the mailbox':
 * the hot-desking policy case, its Policy brief document type and its
 * Deck board, in the frankendesk example set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The frankendesk.d fragment with the hot-desking policy file.
 */
class FrankendeskPolicyFileTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/';

	private const PART = 'example-sets/frankendesk.d/20-hot-desking-policy.json';

	/**
	 * A JSON file under lib/Settings, decoded.
	 *
	 * @param string $path The path below lib/Settings.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function read(string $path): array {
		$data = json_decode((string)file_get_contents(self::SETTINGS.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");
		return $data;
	}//end read()

	/**
	 * The fragment's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return list<array<string, mixed>> The objects.
	 */
	private function objects(string $schema): array {
		return array_values(array_filter($this->read(path: self::PART)['objects'], fn (array $row): bool => $row['schema'] === $schema));
	}//end objects()

	/**
	 * The fragment's Deck cards.
	 *
	 * @return list<array<string, mixed>> The cards' data.
	 */
	private function cards(): array {
		return array_map(fn (array $row): array => $row['data'], $this->read(path: self::PART)['deckCards']);
	}//end cards()

	/**
	 * The case is a policy note on a case type that reads in English, handled by Inês.
	 *
	 * @return void
	 */
	public function testTheCaseIsAnEnglishPolicyNoteOfInes(): void {
		$cases = $this->objects(schema: 'case');
		$this->assertCount(expectedCount: 1, haystack: $cases);
		$this->assertSame(expected: 'beleidsnota', actual: $cases[0]['lookups']['caseType']['where']['identifier']);
		$this->assertSame(expected: 'Hot-desking policy for the Joint Office', actual: $cases[0]['data']['title']);
		$this->assertSame(expected: '{{cast:ines.uid}}', actual: $cases[0]['data']['assignee']);

		$caseType = $this->read(path: 'packages/beleidsnota/case-type.json')['caseType'][0];
		$this->assertSame(expected: 'Policy note', actual: $caseType['title']['en']);
	}//end testTheCaseIsAnEnglishPolicyNoteOfInes()

	/**
	 * Every status and role the case looks up exists in the beleidsnota package.
	 *
	 * @return void
	 */
	public function testEveryLookupNamesWhatThePackageShips(): void {
		$package = $this->read(path: 'packages/beleidsnota/case-type.json');
		$names = [
			'statusType' => array_map(fn (array $row): string => $row['name']['nl'], $package['statusTypes']),
			'roleType' => array_map(fn (array $row): string => $row['name']['nl'], $package['roleTypes']),
			'propertyDefinition' => array_column($package['propertyDefinitions'], 'name'),
		];
		foreach ($this->read(path: self::PART)['objects'] as $object) {
			foreach ($object['lookups'] ?? [] as $key => $lookup) {
				if (isset($names[$lookup['schema']]) === true) {
					$this->assertContains(needle: $lookup['where']['name'], haystack: $names[$lookup['schema']], message: "{$object['key']} $key");
				}
			}
		}
	}//end testEveryLookupNamesWhatThePackageShips()

	/**
	 * The Policy brief document type names a starting document that ships, in English and Dutch.
	 *
	 * @return void
	 */
	public function testThePolicyBriefStartsFromTheDesignedDocument(): void {
		$types = $this->objects(schema: 'documentType');
		$this->assertCount(expectedCount: 1, haystack: $types);
		$this->assertSame(expected: ['en' => 'Policy brief', 'nl' => 'Beleidsnotitie'], actual: $types[0]['data']['name']);
		$this->assertSame(expected: '{{lookup:caseType}}', actual: $types[0]['data']['caseType']);
		$this->assertFileExists(filename: self::SETTINGS.$types[0]['data']['startingFile']);
	}//end testThePolicyBriefStartsFromTheDesignedDocument()

	/**
	 * The board's lists follow the flow of the work, in English.
	 *
	 * @return void
	 */
	public function testTheListsFollowTheFlowOfTheWork(): void {
		$lists = array_values(array_unique(array_column($this->cards(), 'list')));
		$this->assertSame(expected: ['Incoming', 'In progress', 'For decision', 'Done'], actual: $lists);
	}//end testTheListsFollowTheFlowOfTheWork()

	/**
	 * Every card is on Inês's board, shared with all staff, and linked to the case.
	 *
	 * @return void
	 */
	public function testEveryCardIsOnTheSharedBoardOfTheCase(): void {
		foreach ($this->cards() as $card) {
			$this->assertSame(expected: 'Hot-desking policy', actual: $card['board'], message: $card['title']);
			$this->assertSame(expected: '{{cast:ines.uid}}', actual: $card['owner'], message: $card['title']);
			$this->assertSame(expected: ['{{cast:staff.gid}}'], actual: $card['shareWith'], message: $card['title']);
			$this->assertSame(expected: '{{object:fd-hot-desking-policy.id}}', actual: $card['object'], message: $card['title']);
		}
	}//end testEveryCardIsOnTheSharedBoardOfTheCase()

	/**
	 * The done card is in Done, and only that one.
	 *
	 * @return void
	 */
	public function testOnlyTheFinishedCardIsDone(): void {
		foreach ($this->cards() as $card) {
			$this->assertSame(expected: $card['list'] === 'Done', actual: isset($card['done']), message: $card['title']);
		}
	}//end testOnlyTheFinishedCardIsDone()
}//end class
