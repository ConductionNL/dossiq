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
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use InvalidArgumentException;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the card reads and writes.
 *
 * @covers \OCA\Dossiq\Service\Notification\ResidentNoticeTexts
 * @uses   \OCA\Dossiq\Service\Term\NoticeTemplates
 */
class ResidentNoticeTextsTest extends TestCase {

	/**
	 * The saveObject calls, as [object, uuid].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string|null}>
	 */
	public array $saved = [];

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
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query = [], mixed ...$rest): array {
				return array_values(array_filter($this->rows, static fn (array $row): bool => ($row['key'] ?? '') === ($query['key'] ?? ($row['key'] ?? ''))));
			}

			/**
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options = null, mixed ...$rest): array {
				$this->test->saved[] = [$object, $options?->uuid ?? null];
				return $object;
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($configured === true ? $objectService : null);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '7'], ['notice_template_schema', '', '9']]);

		return new ResidentNoticeTexts(settings: $settings, templates: new NoticeTemplates());
	}//end texts()

	/**
	 * The card lists the four notices in the board's order with their standard wording and keys.
	 *
	 * @return void
	 */
	public function testListsTheFourNotices(): void {
		$notices = $this->texts()->list();

		$this->assertSame(['ontvangstbevestiging', 'status-changed', 'hersteltermijn-reminder', 'decision-made'], array_column($notices, 'key'));
		$this->assertSame('Uw zaak {reference} heeft een nieuwe status', $notices[1]['subject']);
		$this->assertSame($notices[1]['subject'], $notices[1]['standardSubject']);
		$this->assertFalse($notices[1]['customised']);
		$this->assertSame(['reference', 'status', 'subjectPhrase'], $notices[1]['placeholders']);
		$this->assertSame(['portal', 'email', 'digital-post'], $notices[0]['channels']);
	}//end testListsTheFourNotices()

	/**
	 * Saving writes the Dutch row with the notice's keys and answers it as customised.
	 *
	 * @return void
	 */
	public function testSaveWritesTheDutchRow(): void {
		$entry = $this->texts()->save(key: 'status-changed', subject: 'Nieuwe status voor {reference}', body: 'Uw zaak staat nu op {status}.');

		$this->assertTrue($entry['customised']);
		$this->assertSame('Nieuwe status voor {reference}', $entry['subject']);
		$this->assertCount(1, $this->saved);
		$this->assertSame(
			['key' => 'status-changed', 'language' => 'nl', 'subject' => 'Nieuwe status voor {reference}', 'body' => 'Uw zaak staat nu op {status}.', 'placeholders' => ['reference', 'status', 'subjectPhrase']],
			$this->saved[0][0]
		);
	}//end testSaveWritesTheDutchRow()

	/**
	 * A save over a stored row updates that row; a restore writes the shipped wording back.
	 *
	 * @return void
	 */
	public function testRestoreWritesTheStandardWordingOverTheStoredRow(): void {
		$entry = $this->texts(stored: [['id' => 'row-1', 'key' => 'decision-made', 'language' => 'nl', 'subject' => 'Eigen', 'body' => 'Eigen']])->restore(key: 'decision-made');

		$this->assertFalse($entry['customised']);
		$this->assertSame('row-1', $this->saved[0][1]);
		$this->assertSame('Er is een besluit genomen over zaak {reference}', $this->saved[0][0]['subject']);
	}//end testRestoreWritesTheStandardWordingOverTheStoredRow()

	/**
	 * An unknown notice, an empty text and a key the notice does not fill are refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testRefusesWhatWouldNotRender(): void {
		$texts = $this->texts();
		foreach ([['extension', 'a', 'b'], ['status-changed', '', 'b'], ['status-changed', 'Zaak {zaaknummer}', 'Beste {naam}']] as [$key, $subject, $body]) {
			try {
				$texts->save(key: $key, subject: $subject, body: $body);
				$this->fail('Expected a refusal for ' . $key);
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}

		$this->assertSame([], $this->saved);
	}//end testRefusesWhatWouldNotRender()

	/**
	 * Without a configured register a save says so.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterIsSaid(): void {
		$this->expectException(RuntimeException::class);
		$this->texts(configured: false)->restore(key: 'ontvangstbevestiging');
	}//end testAnUnconfiguredRegisterIsSaid()

	/**
	 * The preview fills the case number and example values.
	 *
	 * @return void
	 */
	public function testPreviewFillsTheCaseNumber(): void {
		$preview = $this->texts()->preview(key: 'status-changed', subject: 'Zaak {reference}', body: 'Status: {status}{subjectPhrase}', caseNumber: '2026-0110');

		$this->assertSame('Zaak 2026-0110', $preview['subject']);
		$this->assertSame('Status: In behandeling over een dakkapel aan de Lindelaan 4', $preview['body']);
	}//end testPreviewFillsTheCaseNumber()
}//end class
