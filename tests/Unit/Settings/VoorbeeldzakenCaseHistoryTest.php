<?php

/**
 * What the resident's case page shows of Esther van Dam's Woo request in the
 * Voorbeeldzaken example set: the public timeline and the published documents.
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

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Portal\PortalCaseDocuments;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * MVZ-2026-1187 fills 'Wat er is gebeurd' and 'Stukken' on its portal case page, as board rijkshuisstijl/PtCase draws them.
 */
class VoorbeeldzakenCaseHistoryTest extends TestCase {

	private const DIR = __DIR__.'/../../../lib/Settings/example-sets';

	private const CASE_REF = '{{object:mvz-woo-servicepunt.id}}';

	/**
	 * The voorbeeldzaken fragment, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$data = json_decode((string)file_get_contents(self::DIR.'/voorbeeldzaken.json'), true);
		$this->assertIsArray(actual: $data, message: 'voorbeeldzaken.json must parse');

		return $data;
	}//end set()

	/**
	 * The timeline entries of the set on the case.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entries(): array {
		return array_values(
			array_filter(
				($this->set()['timelineEntries'] ?? []),
				static fn (array $row): bool => $row['data']['object'] === self::CASE_REF
			)
		);
	}//end entries()

	/**
	 * Four public entries, each of a kind dossiq declares, with that kind's required fields and allowed values.
	 *
	 * @return void
	 */
	public function testTheCaseHasFourPublicEntriesOfDeclaredKinds(): void {
		$entries = $this->entries();
		$this->assertCount(expectedCount: 4, haystack: $entries);

		$declared = [];
		foreach (TimelineKindsInterface::DECLARATIONS as $declaration) {
			$declared[$declaration['slug']] = $declaration;
		}

		foreach ($entries as $row) {
			$data = $row['data'];
			$this->assertSame(expected: 'public', actual: $data['visibility'], message: $row['key']);
			$this->assertArrayHasKey(key: $data['kind'], array: $declared, message: $row['key']);
			$kind = $declared[$data['kind']];
			foreach ($kind['required'] as $field) {
				$this->assertArrayHasKey(key: $field, array: $data['fields'], message: $row['key'].' needs '.$field);
			}

			foreach ($data['fields'] as $field => $value) {
				$this->assertArrayHasKey(key: $field, array: $kind['properties'], message: $row['key'].': '.$field);
				if (isset($kind['properties'][$field]['enum']) === true) {
					$this->assertContains(needle: $value, haystack: $kind['properties'][$field]['enum'], message: $row['key'].': '.$field);
				}
			}

			$this->assertNotSame(expected: '', actual: trim($data['message']));
			$this->assertMatchesRegularExpression(pattern: '/^\{\{datetime:-\d+ \d\d:\d\d\}\}$/', string: $data['at']);
		}
	}//end testTheCaseHasFourPublicEntriesOfDeclaredKinds()

	/**
	 * The acknowledgement letter is linked to the case, has its file, and passes the portal's own publication rule.
	 *
	 * @return void
	 */
	public function testTheAcknowledgementLetterIsAPublishedDocumentOfTheCase(): void {
		$objects = [];
		foreach ($this->set()['objects'] as $object) {
			$objects[$object['key']] = $object;
		}

		$document = $objects['mvz-servicepunt-doc-ontvangstbevestiging'];
		$join     = $objects['mvz-servicepunt-zio-ontvangstbevestiging'];
		$this->assertSame(expected: 'informatieobject', actual: $document['schema']);
		$this->assertSame(expected: self::CASE_REF, actual: $join['data']['case']);
		$this->assertSame(expected: '{{object:mvz-servicepunt-doc-ontvangstbevestiging.id}}', actual: $join['data']['informatieobject']);
		$this->assertFileExists(filename: self::DIR.'/'.$document['files'][0]['path']);

		$documents = new PortalCaseDocuments(
			settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$this->assertTrue(condition: $documents->isPublished(document: $document['data'], isDecision: false));

		// The portal lists a document only when it names its file; a change runs after the file is attached.
		$changes = array_values(
			array_filter(
				($this->set()['changes'] ?? []),
				static fn (array $change): bool => $change['object'] === 'mvz-servicepunt-doc-ontvangstbevestiging'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $changes);
		$this->assertSame(
			expected: ['fileId' => '{{file:mvz-servicepunt-doc-ontvangstbevestiging.0}}'],
			actual: $changes[0]['set']
		);
	}//end testTheAcknowledgementLetterIsAPublishedDocumentOfTheCase()
}//end class
