<?php

/**
 * The Deck board of the Wdto project in the voorbeeldzaken set, for the
 * ministry movie 'working from the mailbox'.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The voorbeeldzaken.d fragment with the Wdto project board.
 */
class VoorbeeldzakenWdtoBoardTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/example-sets/';

	private const PART = 'voorbeeldzaken.d/20-wdto-project-board.json';

	/**
	 * A JSON file of the example sets, decoded.
	 *
	 * @param string $path The path below example-sets.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		$data = json_decode((string)file_get_contents(self::SETTINGS.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");
		return $data;
	}//end read()

	/**
	 * The fragment's cards, in file order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cards(): array {
		return array_map(fn (array $row): array => $row['data'], $this->read(path: self::PART)['deckCards']);
	}//end cards()

	/**
	 * The lists come in the order of the movie's flow, since a list is written where its first card is.
	 *
	 * @return void
	 */
	public function testTheListsFollowTheFlowOfTheWork(): void {
		$lists = array_values(array_unique(array_column($this->cards(), 'list')));
		$this->assertSame(expected: ['Binnengekomen', 'In behandeling', 'Ter besluitvorming', 'Afgerond'], actual: $lists);
	}//end testTheListsFollowTheFlowOfTheWork()

	/**
	 * Every card is on Wouter's one board, shared with every employee, so assignees and managers see it.
	 *
	 * @return void
	 */
	public function testEveryCardIsOnWoutersSharedBoard(): void {
		foreach ($this->cards() as $card) {
			$this->assertSame(expected: 'Wet digitale toegang overheid', actual: $card['board'], message: $card['title']);
			$this->assertSame(expected: '{{cast:wouter.uid}}', actual: $card['owner'], message: $card['title']);
			$this->assertSame(expected: ['{{cast:medewerkers.gid}}'], actual: $card['shareWith'], message: $card['title']);
		}
	}//end testEveryCardIsOnWoutersSharedBoard()

	/**
	 * Every card hangs on a case the set declares, and its assignees are people of the Wdto work.
	 *
	 * @return void
	 */
	public function testEveryCardIsOnADeclaredCaseWithCastPeople(): void {
		$keys = array_column($this->read(path: 'voorbeeldzaken.json')['objects'], 'key');
		foreach ($this->cards() as $card) {
			$this->assertMatchesRegularExpression(pattern: '/^\{\{object:([a-z0-9-]+)\.id\}\}$/', string: $card['object']);
			preg_match('/^\{\{object:([a-z0-9-]+)\.id\}\}$/', $card['object'], $match);
			$this->assertContains(needle: $match[1], haystack: $keys, message: $card['title']);
			foreach ($card['assignees'] ?? [] as $assignee) {
				$this->assertMatchesRegularExpression(pattern: '/^\{\{cast:(wouter|daan|yasmin)\.uid\}\}$/', string: $assignee);
			}
		}
	}//end testEveryCardIsOnADeclaredCaseWithCastPeople()

	/**
	 * The done card is in Afgerond, and only that one.
	 *
	 * @return void
	 */
	public function testOnlyTheFinishedCardIsDone(): void {
		foreach ($this->cards() as $card) {
			$this->assertSame(expected: $card['list'] === 'Afgerond', actual: isset($card['done']), message: $card['title']);
		}
	}//end testOnlyTheFinishedCardIsDone()
}//end class
