<?php

/**
 * Unit tests for EmailArchivalService: a linked message filed and recorded on its case.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use InvalidArgumentException;
use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\Email\InboundMessageDocument;
use OCA\Dossiq\Service\EmailArchivalService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The archive record written for a linked message, the audit line, and the PDF retry bookkeeping.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\EmailArchivalService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class EmailArchivalServiceTest extends TestCase {

	/**
	 * A fake OpenRegister object service: records saves, searches and audit events.
	 *
	 * @param list<array<string, mixed>> $rows     What a search answers.
	 * @param bool                       $saveFail Whether saveObject throws.
	 * @param bool                       $audit    Whether it has logEvent.
	 *
	 * @return object
	 */
	private function store(array $rows=[], bool $saveFail=false, bool $audit=true): object {
		if ($audit === false) {
			return new class($rows, $saveFail) {
				public array $saved = [];
				public array $queries = [];
				public function __construct(private array $rows, private bool $saveFail) {
				}
				public function searchObjects(array $query): array {
					$this->queries[] = $query;
					return $this->rows;
				}
				public function saveObject(array $object, object $options): array {
					if ($this->saveFail === true) {
						throw new RuntimeException('store down');
					}
					$this->saved[] = [$object, $options->target->register, $options->target->schema];
					return $object;
				}
			};
		}

		return new class($rows, $saveFail) {
			public array $saved = [];
			public array $queries = [];
			public array $events = [];
			public function __construct(private array $rows, private bool $saveFail) {
			}
			public function searchObjects(array $query): array {
				$this->queries[] = $query;
				return $this->rows;
			}
			public function saveObject(array $object, object $options): array {
				if ($this->saveFail === true) {
					throw new RuntimeException('store down');
				}
				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				return $object;
			}
			public function logEvent(string $caseId, string $type, array $payload): void {
				if ($caseId === 'audit-breaks') {
					throw new RuntimeException('audit down');
				}
				$this->events[] = [$caseId, $type, $payload];
			}
		};
	}//end store()

	/**
	 * The service over a store and config, with the message filed as the given document id.
	 *
	 * @param ?object               $store    The object service.
	 * @param array<string, string> $config   Config values.
	 * @param string                $document The filed document id ('' = no source).
	 * @param ?LoggerInterface      $logger   The logger.
	 *
	 * @return EmailArchivalService
	 */
	private function service(?object $store, array $config=['register' => '5', 'case_document_schema' => '7'], string $document='doc-1', ?LoggerInterface $logger=null): EmailArchivalService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($config[$key] ?? ''));
		$correspondents = $this->createMock(CorrespondentWriter::class);
		$correspondents->method('partyHolding')->willReturnCallback(fn (string $caseId, string $address) => ($address === 'anna@example.nl' ? 'party-anna' : ''));
		$message = $this->createMock(InboundMessageDocument::class);
		$message->method('file')->willReturn($document);

		return new EmailArchivalService($settings, ($logger ?? $this->createMock(LoggerInterface::class)), $correspondents, $message);
	}//end service()

	/**
	 * A linked message is filed, its record saved with the sender's party and document, and the link audited.
	 *
	 * @return void
	 */
	public function testALinkedMessageIsRecordedAndAudited(): void {
		$store = $this->store();
		$meta = ['mailMessageId' => 'm-1', 'subject' => 'Bezwaar', 'from' => 'anna@example.nl', 'to' => 'zaken@gemeente.nl', 'sentAt' => '2026-12-01T10:00:00Z', 'sizeBytes' => 2048];

		$answer = $this->service($store)->archiveLinkedEmail('case-1', $meta);

		$this->assertSame(['sync', 'pending'], [$answer['mode'], $answer['pdfStatus']]);
		$this->assertStringStartsWith('archival-', $answer['archivalId']);
		$this->assertCount(1, $store->saved);
		[$record, $register, $schema] = $store->saved[0];
		$this->assertSame(['5', '7'], [$register, $schema]);
		$this->assertSame($answer['archivalId'], $record['archivalId']);
		unset($record['archivalId']);
		$this->assertSame(
			[
				'case' => 'case-1', 'source' => 'email', 'sender' => 'party-anna', 'direction' => 'incoming',
				'mailMessageId' => 'm-1', 'subject' => 'Bezwaar', 'from' => 'anna@example.nl', 'to' => 'zaken@gemeente.nl',
				'sentAt' => '2026-12-01T10:00:00Z', 'sizeBytes' => 2048, 'pdfStatus' => 'pending', 'pdfAttempts' => 0, 'document' => 'doc-1',
			],
			$record
		);
		$this->assertSame([['case-1', 'email_linked', ['mailMessageId' => 'm-1', 'subject' => 'Bezwaar', 'mode' => 'sync']]], $store->events);
	}//end testALinkedMessageIsRecordedAndAudited()

	/**
	 * A message above the sync threshold is archived async; exactly at it, still sync.
	 *
	 * @return void
	 */
	public function testALargeMessageIsArchivedAsync(): void {
		$this->assertSame('async', $this->service($this->store())->archiveLinkedEmail('c', ['sizeBytes' => (5 * 1024 * 1024 + 1)])['mode']);
		$this->assertSame('sync', $this->service($this->store())->archiveLinkedEmail('c', ['sizeBytes' => (5 * 1024 * 1024)])['mode']);
	}//end testALargeMessageIsArchivedAsync()

	/**
	 * Without a case id nothing is archived.
	 *
	 * @return void
	 */
	public function testACaseIsRequired(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service($this->store())->archiveLinkedEmail('', []);
	}//end testACaseIsRequired()

	/**
	 * A message without a source is skipped: nothing saved, nothing audited, a warning logged.
	 *
	 * @return void
	 */
	public function testAMessageWithoutASourceIsSkipped(): void {
		$store = $this->store();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('has no source to file'), ['case' => 'case-1', 'mailMessageId' => 'm-9']);

		$answer = $this->service($store, document: '', logger: $logger)->archiveLinkedEmail('case-1', ['mailMessageId' => 'm-9']);

		$this->assertSame('skipped', $answer['pdfStatus']);
		$this->assertSame([[], []], [$store->saved, $store->events]);
	}//end testAMessageWithoutASourceIsSkipped()

	/**
	 * Without a document schema the record is not saved and that is logged; without a store nothing happens.
	 *
	 * @return void
	 */
	public function testNoSaveWithoutTheSchemaOrStore(): void {
		$store = $this->store();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('case_document_schema unconfigured'));
		$this->assertSame('pending', $this->service($store, ['register' => '5'], logger: $logger)->archiveLinkedEmail('c', [])['pdfStatus']);
		$this->assertSame([], $store->saved);
		$this->assertCount(1, $store->events);

		$this->assertSame('pending', $this->service(null)->archiveLinkedEmail('c', [])['pdfStatus']);
	}//end testNoSaveWithoutTheSchemaOrStore()

	/**
	 * A failing save and a failing audit do not fail the archive; both are logged.
	 *
	 * @return void
	 */
	public function testAFailingSaveOrAuditIsLoggedNotThrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Failed to persist email archival document', $this->callback(fn (array $c) => $c['error'] === 'store down'));
		$this->assertSame('pending', $this->service($this->store(saveFail: true), logger: $logger)->archiveLinkedEmail('c', [])['pdfStatus']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('Audit append failed (non-fatal)', $this->callback(fn (array $c) => $c['error'] === 'audit down'));
		$this->assertSame('pending', $this->service($this->store(), logger: $logger)->archiveLinkedEmail('audit-breaks', [])['pdfStatus']);
	}//end testAFailingSaveOrAuditIsLoggedNotThrown()

	/**
	 * A store without an audit hook falls back to an info log line.
	 *
	 * @return void
	 */
	public function testWithoutAnAuditHookTheLinkIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('Audit hook unavailable'), $this->callback(fn (array $c) => $c['caseId'] === 'c' && $c['eventType'] === 'email_linked'));

		$this->service($this->store(audit: false), logger: $logger)->archiveLinkedEmail('c', []);
	}//end testWithoutAnAuditHookTheLinkIsLogged()

	/**
	 * Marking a failure saves the record with failed status, the error and one more attempt.
	 *
	 * @return void
	 */
	public function testMarkFailedCountsTheAttempt(): void {
		$store = $this->store([['archivalId' => 'a-1', 'pdfAttempts' => 1, 'subject' => 'x']]);

		$this->assertTrue($this->service($store)->markFailed('a-1', 'renderer timeout'));

		$this->assertSame(['archivalId' => 'a-1', '_limit' => 1, '@self' => ['register' => 5, 'schema' => 7]], $store->queries[0]);
		[$record] = $store->saved[0];
		$this->assertSame(['failed', 'renderer timeout', 2, 'x'], [$record['pdfStatus'], $record['pdfLastError'], $record['pdfAttempts'], $record['subject']]);
		$this->assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $record['pdfFailedAt']));
	}//end testMarkFailedCountsTheAttempt()

	/**
	 * Marking a failure is false for an unknown record, without a store or schema, or when the save fails.
	 *
	 * @return void
	 */
	public function testMarkFailedIsFalseWhenNothingCanBeUpdated(): void {
		$this->assertFalse($this->service($this->store([]))->markFailed('a-1', 'e'), 'unknown');
		$this->assertFalse($this->service(null)->markFailed('a-1', 'e'), 'no store');
		$this->assertFalse($this->service($this->store([['archivalId' => 'a-1']]), ['register' => '5'])->markFailed('a-1', 'e'), 'no schema');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Failed to update archival record', ['archivalId' => 'a-1', 'error' => 'store down']);
		$this->assertFalse($this->service($this->store([['archivalId' => 'a-1']], saveFail: true), logger: $logger)->markFailed('a-1', 'e'), 'save fails');
	}//end testMarkFailedIsFalseWhenNothingCanBeUpdated()

	/**
	 * When OpenRegister goes away after the record was read, marking the
	 * failure is false, nothing is saved and no failed write is logged.
	 *
	 * @return void
	 */
	public function testMarkFailedIsFalseWhenTheStoreGoesAwayBeforeTheWrite(): void {
		$store = $this->store([['archivalId' => 'a-1', 'pdfAttempts' => 1]]);
		$reads = 0;
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturnCallback(
			static function () use ($store, &$reads): ?object {
				$reads++;
				return ($reads <= 2) ? $store : null;
			}
		);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => (['register' => '5', 'case_document_schema' => '7'][$key] ?? ''));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$service = new EmailArchivalService($settings, $logger, $this->createMock(CorrespondentWriter::class), $this->createMock(InboundMessageDocument::class));

		$this->assertFalse($service->markFailed('a-1', 'e'));
		$this->assertSame(3, $reads);
		$this->assertSame([], $store->saved);
	}//end testMarkFailedIsFalseWhenTheStoreGoesAwayBeforeTheWrite()

	/**
	 * Failed archivals are searched by status and limit, and rows tried three times are left out.
	 *
	 * @return void
	 */
	public function testFailedArchivalsLeaveOutExhaustedRows(): void {
		$store = $this->store([['id' => 'a', 'pdfAttempts' => 0], ['id' => 'b', 'pdfAttempts' => 3], ['id' => 'c', 'pdfAttempts' => 2], ['id' => 'd']]);

		$rows = $this->service($store)->listFailedArchivals(10);

		$this->assertSame(['a', 'c', 'd'], array_column($rows, 'id'));
		$this->assertSame(['source' => 'email', 'pdfStatus' => 'failed', '_limit' => 10, '@self' => ['register' => 5, 'schema' => 7]], $store->queries[0]);
		$this->assertSame([], $this->service(null)->listFailedArchivals());
	}//end testFailedArchivalsLeaveOutExhaustedRows()
}//end class
