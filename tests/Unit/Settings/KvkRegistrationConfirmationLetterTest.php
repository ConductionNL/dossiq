<?php

/**
 * The registration confirmation letter on Fenna Roelofs' registration case in
 * dossiq's part of the KvK example set: the .docx a case handler edits in the
 * word processor from the case's files.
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
 * The KvK demo has a document on HR-2026-0412 that opens in the word processor.
 */
class KvkRegistrationConfirmationLetterTest extends TestCase {

	private const CASE_KEY = 'kvk-goudenkorst-inschrijving';

	private const DOC = 'kvk-goudenkorst-inschrijving-doc-bevestiging-inschrijving';

	/**
	 * The kvk set, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$data = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);
		$this->assertIsArray(actual: $data, message: 'kvk.json must parse');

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
	 * The letter is a Word document on the case, its file named by a change so dossiq opens it.
	 *
	 * @return void
	 */
	public function testTheLetterIsADocumentOnTheCase(): void {
		$doc = $this->object(key: self::DOC);
		$this->assertSame(expected: 'informatieobject', actual: $doc['schema']);
		$this->assertSame(expected: 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx', actual: $doc['data']['fileName']);
		$this->assertSame(expected: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', actual: $doc['data']['format']);
		$this->assertSame(expected: 'outgoing', actual: $doc['data']['direction']);

		$link = $this->object(key: 'kvk-goudenkorst-inschrijving-zio-bevestiging-inschrijving');
		$this->assertSame(expected: '{{object:'.self::CASE_KEY.'.id}}', actual: $link['data']['case']);
		$this->assertSame(expected: '{{object:'.self::DOC.'.id}}', actual: $link['data']['informatieobject']);

		$fileIds = [];
		foreach ($this->set()['changes'] as $change) {
			if (isset($change['set']['fileId']) === true) {
				$fileIds[$change['object']] = $change['set']['fileId'];
			}
		}

		$this->assertSame(expected: '{{file:'.self::DOC.'.0}}', actual: $fileIds[self::DOC] ?? null);
	}//end testTheLetterIsADocumentOnTheCase()

	/**
	 * The letter is Dutch, addressed to Fenna Roelofs, names the case and the trade names, and is signed by Sanne.
	 *
	 * @return void
	 */
	public function testTheLetterSaysWhatTheMovieShows(): void {
		$path = __DIR__.'/../../../lib/Settings/example-sets/'.$this->object(key: self::DOC)['files'][0]['path'];
		$this->assertFileExists(filename: $path);
		$zip = new \ZipArchive();
		$this->assertTrue(condition: $zip->open($path) === true, message: 'the letter is a docx');
		$body = (string)$zip->getFromName('word/document.xml');
		$zip->close();

		$needles = [
			'mevrouw F. Roelofs',
			'Bakkerij De Gouden Korst',
			'Broodmarkt 12',
			'3811 KX Amersfoort',
			'HR-2026-0412',
			'De Gouden Korst Banket',
			'Vastgelegde gegevens',
			'Sanne Verhoeven',
			'team Registratie',
			'w:val="nl-NL"',
		];
		foreach ($needles as $needle) {
			$this->assertStringContainsString(needle: $needle, haystack: $body.(string)file_get_contents('zip://'.$path.'#word/styles.xml'));
		}
	}//end testTheLetterSaysWhatTheMovieShows()

	/**
	 * The case handler can open set documents: the informatieobject read rule admits dossiq-medewerkers.
	 *
	 * @return void
	 */
	public function testTheHandlerMayOpenTheLetter(): void {
		$members = [];
		foreach ($this->set()['groups'] ?? [] as $group) {
			$members[$group['group']] = $group['members'];
		}

		$this->assertContains(needle: 'sanneverhoeven', haystack: $members['dossiq-medewerkers'] ?? []);
	}//end testTheHandlerMayOpenTheLetter()
}//end class
