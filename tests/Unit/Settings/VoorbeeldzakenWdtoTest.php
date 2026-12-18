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

		// The route's open paraaf on this nota is the director's; Hans Koster's parafen on other stukken in the Wdto dossier are not,
		// and the legislative check and the regulator's advice are finished tasks of the route (DqNota Taken).
		$onNota = static fn (array $row): bool => $row['data']['objectUuid'] === '{{object:'.self::NOTA.'.id}}' && $row['data']['assignee'] !== '{{cast:hans.uid}}' && $row['data']['state'] !== 'completed';
		$paraaf = array_values(array_filter($this->set()['tasks'], $onNota));
		$this->assertCount(expectedCount: 1, haystack: $paraaf);
		$this->assertSame(expected: '{{cast:annemiek.uid}}', actual: $paraaf[0]['data']['assignee']);
		$this->assertSame(expected: '{{date:0}}', actual: $paraaf[0]['data']['dueAt']);
	}//end testTheNoteWaitsForTheMinisterstaf()

	/**
	 * At the paraaf step the note is the director's to act on, while Wouter stays its writer (Ruben, 5 Dec: option a).
	 *
	 * @return void
	 */
	public function testTheDirectorHoldsTheNoteAndWouterWroteIt(): void {
		$nota = $this->object(key: self::NOTA);
		$this->assertSame(expected: '{{cast:annemiek.uid}}', actual: $nota['data']['assignee']);

		$writer = $this->object(key: 'mvz-nota-wdto-opsteller');
		$this->assertSame(expected: 'role', actual: $writer['schema']);
		$this->assertSame(expected: 'Opsteller', actual: $writer['lookups']['roleType']['where']['name']);
		$this->assertSame(expected: '{{object:'.self::NOTA.'.id}}', actual: $writer['data']['case']);
		$this->assertSame(expected: '{{cast:wouter.uid}}', actual: $writer['data']['participant']);

		// The role type the lookup names ships with the beleidsnota package.
		$caseType = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/packages/beleidsnota/case-type.json'), true);
		$names    = array_map(static fn (array $type): string => $type['name']['nl'], $caseType['roleTypes']);
		$this->assertContains(needle: 'Opsteller', haystack: $names);
	}//end testTheDirectorHoldsTheNoteAndWouterWroteIt()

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
	/**
	 * The note itself is a document on the case, as board DocNota opens it in the word processor:
	 * version 3 with its three review comments, its file named by a change so dossiq opens it.
	 *
	 * @return void
	 */
	public function testTheNoteIsADocumentOnTheCase(): void {
		$doc = $this->object(key: 'mvz-nota-wdto-doc-nota');
		$this->assertSame(expected: 'informatieobject', actual: $doc['schema']);
		$this->assertSame(expected: 'Nota hoofdlijnen Wdto v3.docx', actual: $doc['data']['fileName']);
		$this->assertSame(expected: 'draft', actual: $doc['data']['status']);
		$this->assertSame(expected: 'internal', actual: $doc['data']['direction']);

		$readers = [];
		foreach ($this->set()['groups'] ?? [] as $group) {
			$readers[$group['group']] = $group['members'];
		}

		// The informatieobject read rule admits dossiq-medewerkers: the nota's author, co-signer, director and commenters are in it.
		foreach (['wouter', 'daan', 'annemiek', 'femke', 'yasmin'] as $member) {
			$this->assertContains(needle: $member, haystack: $readers['dossiq-medewerkers'] ?? [], message: $member);
		}

		// The reporting audience (controllers) holds the two managers, so Hans's lead-time chart is not refused.
		$this->assertSame(expected: ['hans', 'annemiek'], actual: $readers['controllers'] ?? null);

		$link = $this->object(key: 'mvz-nota-wdto-zio-nota');
		$this->assertSame(expected: '{{object:'.self::NOTA.'.id}}', actual: $link['data']['case']);
		$this->assertSame(expected: '{{object:mvz-nota-wdto-doc-nota.id}}', actual: $link['data']['informatieobject']);

		$fileIds = [];
		foreach ($this->set()['changes'] as $change) {
			if (isset($change['set']['fileId']) === true) {
				$fileIds[$change['object']] = $change['set']['fileId'];
			}
		}

		$this->assertSame(expected: '{{file:mvz-nota-wdto-doc-nota.0}}', actual: $fileIds['mvz-nota-wdto-doc-nota'] ?? null);

		$path = __DIR__.'/../../../lib/Settings/example-sets/'.$doc['files'][0]['path'];
		$this->assertFileExists(filename: $path);
		$zip = new \ZipArchive();
		$this->assertTrue(condition: $zip->open($path) === true, message: 'the nota is a docx');
		$body     = (string)$zip->getFromName('word/document.xml');
		$comments = (string)$zip->getFromName('word/comments.xml');
		$zip->close();
		$this->assertStringContainsString(needle: 'Nota 2026-0471', haystack: $body);
		$this->assertStringContainsString(needle: 'Ministerie van Voorbeeldzaken', haystack: $body);
		$this->assertSame(expected: 3, actual: substr_count($comments, '<w:comment '));
		foreach (['Daan Mulder', 'Femke de Wit', 'Yasmin Bouzid'] as $author) {
			$this->assertStringContainsString(needle: 'w:author="'.$author.'"', haystack: $comments);
		}
	}//end testTheNoteIsADocumentOnTheCase()
}//end class
