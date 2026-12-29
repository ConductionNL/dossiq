<?php

/**
 * ResidentNoticeTexts: the card's four notices, saved, restored and previewed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use InvalidArgumentException;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * What the card reads and writes.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\ResidentNoticeTexts::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\NoticeTemplates::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ResidentNoticeTextsTest extends TestCase {

	/**
	 * The saveObject calls, as [object, uuid].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string|null}>
	 */
	public array $saved = [];

	/**
	 * The search queries, as the register was asked.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $queries = [];

	/**
	 * The texts over a register holding these noticeTemplate rows.
	 *
	 * @param array<int, array<string, mixed>> $stored The register's rows.
	 * @param bool                             $configured Whether the register and schema are set.
	 *
	 * @return ResidentNoticeTexts
	 */
	private function texts(array $stored = [], bool $configured = true): ResidentNoticeTexts {
		$test = $this;
		$objectService = new class($stored, $test) {
			/**
			 * @param array<int, array<string, mixed>> $rows The rows.
			 * @param ResidentNoticeTextsTest           $test The test, which records the saves.
			 */
			public function __construct(private array $rows, private ResidentNoticeTextsTest $test) {
			}

			/**
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$rest The scope.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query = [], mixed ...$rest): array {
				$this->test->queries[] = $query;
				$key = ($query['key'] ?? null);

				return array_values(array_filter($this->rows, static fn (array $row): bool => $key === null || ($row['key'] ?? '') === $key));
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The save options.
			 * @param mixed                ...$rest The scope.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null, mixed ...$rest): array {
				$this->test->saved[] = [$object, $options?->uuid ?? null];
				return $object;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		if ($configured === false) {
			$objectService = null;
		}

		$settings->method('getObjectService')->willReturn(value: $objectService);
		$settings->method('getConfigValue')->willReturnMap(valueMap: [['register', '', '7'], ['notice_template_schema', '', '9']]);

		return new ResidentNoticeTexts(settings: $settings, templates: new NoticeTemplates());
	}//end texts()

	/**
	 * The card lists the four notices in the board's order with their standard wording and keys.
	 *
	 * @return void
	 */
	public function testListsTheFourNotices(): void {
		$notices = $this->texts()->list();

		$this->assertSame(
			expected: ['ontvangstbevestiging', 'status-changed', 'hersteltermijn-reminder', 'decision-made'],
			actual: array_column($notices, 'key')
		);
		$this->assertSame(expected: 'Uw zaak {reference} heeft een nieuwe status', actual: $notices[1]['subject']);
		$this->assertSame(expected: $notices[1]['subject'], actual: $notices[1]['standardSubject']);
		$this->assertFalse(condition: $notices[1]['customised']);
		$this->assertSame(expected: ['reference', 'status', 'subjectPhrase'], actual: $notices[1]['placeholders']);
		$this->assertSame(expected: ['portal', 'email', 'digital-post'], actual: $notices[0]['channels']);
	}//end testListsTheFourNotices()

	/**
	 * Saving writes the Dutch row with the notice's keys and answers it as customised.
	 *
	 * @return void
	 */
	public function testSaveWritesTheDutchRow(): void {
		$entry = $this->texts()->save(key: 'status-changed', subject: 'Nieuwe status voor {reference}', body: 'Uw zaak staat nu op {status}.');

		$this->assertTrue(condition: $entry['customised']);
		$this->assertSame(expected: 'Nieuwe status voor {reference}', actual: $entry['subject']);
		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(
			expected: [
				'key' => 'status-changed',
				'language' => 'nl',
				'subject' => 'Nieuwe status voor {reference}',
				'body' => 'Uw zaak staat nu op {status}.',
				'placeholders' => ['reference', 'status', 'subjectPhrase'],
			],
			actual: $this->saved[0][0]
		);
	}//end testSaveWritesTheDutchRow()

	/**
	 * Saving updates the stored Dutch row, found past a row of another language, by its register id.
	 *
	 * @return void
	 */
	public function testSaveUpdatesTheStoredDutchRow(): void {
		$stored = [
			['key' => 'status-changed', 'language' => 'en', 'id' => 'row-en'],
			['key' => 'status-changed', 'language' => 'nl', '@self' => ['id' => 'row-nl']],
		];

		$this->texts(stored: $stored)->save(key: 'status-changed', subject: 'Nieuwe status', body: 'Uw zaak staat nu op {status}.');

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'row-nl', actual: $this->saved[0][1]);
		$this->assertSame(expected: 'status-changed', actual: $this->queries[0]['key']);
		$this->assertSame(expected: 'nl', actual: $this->queries[0]['language']);
		$this->assertSame(expected: 10, actual: $this->queries[0]['_limit']);
	}//end testSaveUpdatesTheStoredDutchRow()

	/**
	 * A save over a stored row updates that row; a restore writes the shipped wording back.
	 *
	 * @return void
	 */
	public function testRestoreWritesTheStandardWordingOverTheStoredRow(): void {
		$stored = [['id' => 'row-1', 'key' => 'decision-made', 'language' => 'nl', 'subject' => 'Eigen', 'body' => 'Eigen']];
		$entry = $this->texts(stored: $stored)->restore(key: 'decision-made');

		$this->assertFalse(condition: $entry['customised']);
		$this->assertSame(expected: 'row-1', actual: $this->saved[0][1]);
		$this->assertSame(expected: 'Er is een besluit genomen over zaak {reference}', actual: $this->saved[0][0]['subject']);
	}//end testRestoreWritesTheStandardWordingOverTheStoredRow()

	/**
	 * An unknown notice, an empty text and a key the notice does not fill are refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testRefusesWhatWouldNotRender(): void {
		$texts = $this->texts();
		$refused = [['extension', 'a', 'b'], ['status-changed', '', 'b'], ['status-changed', 'Zaak {zaaknummer}', 'Beste {naam}']];
		foreach ($refused as [$key, $subject, $body]) {
			try {
				$texts->save(key: $key, subject: $subject, body: $body);
				$this->fail(message: 'Expected a refusal for ' . $key);
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame(expected: '', actual: $e->getMessage());
			}
		}

		$this->assertSame(expected: [], actual: $this->saved);
	}//end testRefusesWhatWouldNotRender()

	/**
	 * Without a configured register a save says so.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterIsSaid(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->texts(configured: false)->restore(key: 'ontvangstbevestiging');
	}//end testAnUnconfiguredRegisterIsSaid()

	/**
	 * The preview fills the case number and example values.
	 *
	 * @return void
	 */
	public function testPreviewFillsTheCaseNumber(): void {
		$preview = $this->texts()->preview(
			key: 'status-changed',
			subject: 'Zaak {reference}',
			body: 'Status: {status}{subjectPhrase}',
			caseNumber: '2026-0110'
		);

		$this->assertSame(expected: 'Zaak 2026-0110', actual: $preview['subject']);
		$this->assertSame(expected: 'Status: In behandeling over een dakkapel aan de Lindelaan 4', actual: $preview['body']);
	}//end testPreviewFillsTheCaseNumber()
}//end class
