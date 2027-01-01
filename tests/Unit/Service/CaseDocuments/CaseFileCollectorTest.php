<?php

/**
 * Case File Collector Test
 *
 * Collected bytes become a document on the case with their provenance; a
 * collected mail also gets its header fields. The end-to-end path over the
 * real store and projection is in DisclosureGatherAddTest; this test covers the
 * collector's own branches.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-provenance/spec.md#requirement-a-collected-document-carries-its-provenance-for-any-case-type-req-dpv-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\CaseFileCollector;
use OCA\Dossiq\Service\CaseDocuments\CaseMailThreads;
use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\MailHeaderReader;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\CaseFileCollector::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\MailHeaderReader::class)]
class CaseFileCollectorTest extends TestCase {

	private const CASE_ID = 'case-1';

	private DocumentRecordStore&MockObject $store;

	private DocumentProjectionService&MockObject $projection;

	private CaseMailThreads&MockObject $mailThreads;

	/**
	 * The records saved, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	protected function setUp(): void {
		$this->store = $this->createMock(DocumentRecordStore::class);
		$this->projection = $this->createMock(DocumentProjectionService::class);
		$this->mailThreads = $this->createMock(CaseMailThreads::class);
		$this->store->method('saveRecord')->willReturnCallback(
			function (array $record): string {
				$this->saved[] = $record;
				return 'record-1';
			}
		);
	}//end setUp()

	/**
	 * The collector over a mail header reader whose OpenRegister has no parser.
	 *
	 * @return CaseFileCollector The collector.
	 */
	private function collector(): CaseFileCollector {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);

		return new CaseFileCollector(
			store: $this->store,
			projection: $this->projection,
			mailHeaders: new MailHeaderReader(container: $container, logger: $this->createMock(LoggerInterface::class)),
			mailThreads: $this->mailThreads,
		);
	}//end collector()

	/**
	 * A write that yields no file, or a file that yields no record, collects nothing.
	 *
	 * @return void
	 */
	public function testNothingIsCollectedWithoutAFileOrARecord(): void {
		$this->store->method('storeFileOnObject')->willReturnOnConsecutiveCalls(0, 5);
		$this->store->method('findRecord')->willReturn(null);
		$this->projection->method('folderOf')->willReturn(null);

		self::assertSame('', $this->collector()->collect(caseId: self::CASE_ID, fileName: 'a.pdf', content: 'x', provenance: []));
		self::assertSame('', $this->collector()->collect(caseId: self::CASE_ID, fileName: 'a.pdf', content: 'x', provenance: []));
		self::assertSame([], $this->saved);
	}//end testNothingIsCollectedWithoutAFileOrARecord()

	/**
	 * A file the listener did not project is projected here; the provenance lands on it and it joins the case.
	 *
	 * @return void
	 */
	public function testAnUnprojectedFileIsProjectedAndJoined(): void {
		$file = $this->createMock(File::class);
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(5)->willReturn([$file]);
		$this->store->method('storeFileOnObject')->willReturn(5);
		$this->store->method('findRecord')->willReturn(null);
		$this->projection->method('folderOf')->with(self::CASE_ID)->willReturn($folder);
		$this->projection->expects(self::once())->method('projectNode')->with($file)->willReturn(['title' => 'notulen']);
		$this->store->expects(self::once())->method('ensureJoin')->with(self::CASE_ID, 'record-1');

		$recordId = $this->collector()->collect(caseId: self::CASE_ID, fileName: 'notulen.pdf', content: 'x', provenance: ['source' => 'files']);

		self::assertSame('record-1', $recordId);
		self::assertSame(['title' => 'notulen', 'provenance' => ['source' => 'files']], $this->saved[0]);
	}//end testAnUnprojectedFileIsProjectedAndJoined()

	/**
	 * A mail, by name or by the source's MIME type, whose headers cannot be read is marked unreadable.
	 *
	 * @return void
	 */
	public function testAMailWhoseHeadersCannotBeReadIsMarked(): void {
		$this->store->method('storeFileOnObject')->willReturn(5);
		$this->store->method('findRecord')->willReturn(['title' => 'bericht']);
		$this->projection->method('folderOf')->willReturn(null);

		$this->collector()->collect(caseId: self::CASE_ID, fileName: 'bericht', content: 'x', provenance: ['source' => 'm'], mimeType: 'message/rfc822');
		$this->collector()->collect(caseId: self::CASE_ID, fileName: 'bericht.eml', content: 'x', provenance: ['source' => 'm']);

		self::assertSame(['unreadable' => true], $this->saved[0]['provenance']['mail']);
		self::assertSame(['unreadable' => true], $this->saved[1]['provenance']['mail']);
	}//end testAMailWhoseHeadersCannotBeReadIsMarked()

	/**
	 * REQ-WRC-006: a collected mail's provenance carries its conversation; a file that is no mail is never placed in one.
	 *
	 * @return void
	 */
	public function testAMailIsPlacedInItsConversation(): void {
		$this->store->method('storeFileOnObject')->willReturn(5);
		$this->store->method('findRecord')->willReturn(['title' => 'bericht']);
		$this->projection->method('folderOf')->willReturn(null);
		$this->mailThreads->expects(self::once())
			->method('conversationOf')
			->with(self::CASE_ID, 'antwoord.eml', 'mail bytes')
			->willReturn(['threadId' => 'mail-1', 'messageId' => 'b@x', 'parentIds' => ['a@x'], 'sentAt' => '2024-03-13T09:00:00+00:00']);

		$this->collector()->collect(caseId: self::CASE_ID, fileName: 'antwoord.eml', content: 'mail bytes', provenance: ['source' => 'files', 'custodian' => 'Wethouder']);
		$this->collector()->collect(caseId: self::CASE_ID, fileName: 'notulen.pdf', content: 'x', provenance: ['source' => 'files']);

		self::assertSame(
			['source' => 'files', 'custodian' => 'Wethouder', 'mail' => ['unreadable' => true], 'threadId' => 'mail-1', 'messageId' => 'b@x', 'parentIds' => ['a@x'], 'sentAt' => '2024-03-13T09:00:00+00:00'],
			$this->saved[0]['provenance']
		);
		self::assertSame(['source' => 'files'], $this->saved[1]['provenance']);
	}//end testAMailIsPlacedInItsConversation()

	/**
	 * A collected mail whose stored file is in hand gets the headers its reader reads; a folder
	 * holding no file under that id leaves it unreadable without asking the reader.
	 *
	 * @return void
	 */
	public function testAStoredMailIsReadForItsHeaders(): void {
		$file = $this->createMock(File::class);
		$notAFile = $this->createMock(Folder::class);
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnOnConsecutiveCalls([$file], [$notAFile]);
		$this->store->method('storeFileOnObject')->willReturn(5);
		$this->store->method('findRecord')->willReturn(['title' => 'bericht']);
		$this->projection->method('folderOf')->willReturn($folder);
		$headers = $this->createMock(MailHeaderReader::class);
		$headers->method('isMail')->willReturn(true);
		$headers->expects(self::once())->method('read')->with($file)->willReturn(['from' => 'a@x', 'subject' => 'Vraag']);

		$collector = new CaseFileCollector(
			store: $this->store,
			projection: $this->projection,
			mailHeaders: $headers,
			mailThreads: $this->mailThreads,
		);
		$collector->collect(caseId: self::CASE_ID, fileName: 'vraag.eml', content: 'x', provenance: ['source' => 'm']);
		$collector->collect(caseId: self::CASE_ID, fileName: 'vraag.eml', content: 'x', provenance: ['source' => 'm']);

		self::assertSame(['from' => 'a@x', 'subject' => 'Vraag'], $this->saved[0]['provenance']['mail']);
		self::assertSame(['unreadable' => true], $this->saved[1]['provenance']['mail']);
	}//end testAStoredMailIsReadForItsHeaders()

	/**
	 * A collected mail's parties go to the register under the saved record; a file that is no mail writes none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public function testACollectedMailWritesItsPartiesToTheRegister(): void {
		$this->store->method('storeFileOnObject')->willReturn(5);
		$this->store->method('findRecord')->willReturn(['title' => 'bericht']);
		$this->projection->method('folderOf')->willReturn(null);
		$parties = $this->createMock(MailPartyRecords::class);
		$parties->expects(self::once())
			->method('record')
			->with([self::CASE_ID, 'record-1'], ['unreadable' => true])
			->willReturn(1);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(false);

		$collector = new CaseFileCollector(
			store: $this->store,
			projection: $this->projection,
			mailHeaders: new MailHeaderReader(container: $container, logger: $this->createMock(LoggerInterface::class)),
			mailThreads: $this->mailThreads,
			mailParties: $parties,
		);
		$collector->collect(caseId: self::CASE_ID, fileName: 'bericht.eml', content: 'x', provenance: ['source' => 'm']);
		$collector->collect(caseId: self::CASE_ID, fileName: 'notulen.pdf', content: 'x', provenance: ['source' => 'm']);
	}//end testACollectedMailWritesItsPartiesToTheRegister()
}//end class
