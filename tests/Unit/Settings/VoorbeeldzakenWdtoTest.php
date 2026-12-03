<?php

/**
 * The Wdto storyline in dossiq's part of the Voorbeeldzaken example set: the
 * policy note and the Kamervragen the rijkshuisstijl boards DqDossier, DqNota
 * and DqKamervragen draw, with the set's own cast.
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
 * A ministry demo shows a bill in the making: a policy note in the paraaf route and Kamervragen about it.
 */
class VoorbeeldzakenWdtoTest extends TestCase {

	private const NOTA = 'mvz-nota-wdto';

	private const QUESTIONS = ['mvz-kv-wdto-kosten', 'mvz-kv-wdto-websites'];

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
	 * The object row with this key.
	 *
	 * @param string $key The object key.
	 *
	 * @return array<string, mixed>
	 */
	private function object(string $key): array {
		foreach ($this->set()['objects'] as $row) {
			if ($row['key'] === $key) {
				return $row;
			}
		}

		$this->fail(message: "$key is in the set");
	}//end object()

	/**
	 * The note waits for a decision, after the legislative check, as DqNota draws it.
	 *
	 * @return void
	 */
	public function testTheNoteWaitsForTheMinisterstaf(): void {
		$nota = $this->object(key: self::NOTA);
		$this->assertSame(expected: 'beleidsnota', actual: $nota['lookups']['caseType']['where']['identifier']);
		$this->assertSame(expected: '{{lookup:status-ter-besluitvorming}}', actual: $nota['data']['status']);
		$this->assertSame(expected: 'Ter besluitvorming', actual: $nota['lookups']['status-ter-besluitvorming']['where']['name']);
		$this->assertStringContainsString(needle: 'Wdto', haystack: $nota['data']['title']);

		$onNota = static fn (array $row): bool => $row['data']['objectUuid'] === '{{object:'.self::NOTA.'.id}}';
		$paraaf = array_values(array_filter($this->set()['tasks'], $onNota));
		$this->assertCount(expectedCount: 1, haystack: $paraaf);
		$this->assertSame(expected: '{{cast:annemiek.uid}}', actual: $paraaf[0]['data']['assignee']);
		$this->assertSame(expected: '{{date:0}}', actual: $paraaf[0]['data']['dueAt']);
	}//end testTheNoteWaitsForTheMinisterstaf()

	/**
	 * Each Kamervraag on the Wdto and the note name each other, so the case pages link both ways.
	 *
	 * @return void
	 */
	public function testTheKamervragenAndTheNoteNameEachOther(): void {
		$related = [];
		foreach ($this->set()['changes'] as $change) {
			if (isset($change['set']['relatedCases']) === true) {
				$rows = json_decode($change['set']['relatedCases'], true);
				$this->assertIsArray(actual: $rows, message: $change['key']);
				$related[$change['object']] = array_column($rows, 'caseId');
				foreach ($rows as $row) {
					$this->assertContains(needle: $row['aardRelatie'], haystack: ['vervolg', 'onderwerp', 'bijdrage']);
				}
			}
		}

		foreach (self::QUESTIONS as $question) {
			$this->assertSame(expected: 'kamervragen', actual: $this->object(key: $question)['lookups']['caseType']['where']['identifier']);
			$this->assertSame(expected: ['{{object:'.self::NOTA.'.id}}'], actual: $related[$question] ?? null, message: $question);
			$this->assertContains(needle: '{{object:'.$question.'.id}}', haystack: $related[self::NOTA] ?? [], message: self::NOTA);
		}
	}//end testTheKamervragenAndTheNoteNameEachOther()
}//end class
