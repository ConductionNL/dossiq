<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-access-exception/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Portal\PortalCaseDocuments;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A reader of the case who is not listed gets the restricted document from no dossiq path; the listed people, a
 * member of a listed group, the case's handler and an administrator get it from every path.
 *
 * Every dossiq document read is the caller's own read, and the exception is declared on the informatieobject schema's
 * read rule (`restricted`, `accessUsers`, `accessGroups`, kept in step by RestrictedDocumentReaders and tested in
 * DeclaredAccessExceptionsTest), so OpenRegister leaves the document out of a listing and finds nothing on a single
 * read. These tests pin what dossiq's own paths do with that answer; only the stores behind them are doubled.
 *
 * @spec openspec/changes/document-access-exception/specs/document-access-exception/spec.md#requirement-every-path-that-returns-the-document-or-its-file-honours-the-exception
 */
class DocumentAccessExceptionPathsTest extends TestCase {

	private const CASE_ID = 'case-0082';

	/**
	 * The board's two rows: one with the exception, one without.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $docs;

	protected function setUp(): void {
		parent::setUp();
		$this->docs = [
			'offerte' => [
				'id' => 'doc-offerte',
				'title' => 'Offerte verlichting.pdf',
				'fileName' => 'Offerte verlichting.pdf',
				'fileId' => 42,
				'vertrouwelijkheidaanduiding' => 'openbaar',
				'informatieobjecttype' => 'offerte',
				'status' => 'final',
				'direction' => 'outgoing',
				'accessException' => ['users' => ['pieter'], 'groups' => ['woo-team'], 'reason' => 'Bedrijfsgevoelige prijzen'],
			],
			'verzoek' => [
				'id' => 'doc-verzoek',
				'title' => 'Verzoek om informatie.pdf',
				'fileName' => 'Verzoek om informatie.pdf',
				'fileId' => 43,
				'vertrouwelijkheidaanduiding' => 'openbaar',
				'informatieobjecttype' => 'verzoek',
				'status' => 'final',
				'direction' => 'outgoing',
			],
		];
	}//end setUp()

	public function testDetailAndDownloadAnswer404ForAReaderWhoIsNotListed(): void {
		// The caller's read of a document whose exception does not name them finds nothing.
		$service = $this->createMock(CaseDocumentsService::class);
		$service->method('getInformatieobject')->willReturn(null);
		$documents = $this->createMock(ZgwDocumentService::class);
		$documents->expects($this->never())->method('getContent');
		$reader = new InformatieobjectReader($service, $documents);

		$refused = $reader->loadReadable(infoObjectId: 'doc-offerte');
		$this->assertInstanceOf(JSONResponse::class, $refused);
		$this->assertSame(404, $refused->getStatus());
		$this->assertNotNull($reader->guardReadable(infoObjectId: 'doc-offerte'));
	}//end testDetailAndDownloadAnswer404ForAReaderWhoIsNotListed()

	public function testAListedReaderGetsTheDocument(): void {
		$service = $this->createMock(CaseDocumentsService::class);
		$service->method('getInformatieobject')->willReturn($this->docs['offerte']);
		$reader = new InformatieobjectReader($service, $this->createMock(ZgwDocumentService::class));

		$this->assertSame($this->docs['offerte'], $reader->loadReadable(infoObjectId: 'doc-offerte'));
		$this->assertNull($reader->guardReadable(infoObjectId: 'doc-offerte'));
	}//end testAListedReaderGetsTheDocument()

	public function testTheResidentPortalNeverShowsIt(): void {
		$portal = new PortalCaseDocuments($this->createMock(SettingsService::class), new NullLogger());

		$this->assertFalse($portal->isPublished(document: $this->docs['offerte'], isDecision: true));
		$this->assertTrue($portal->isPublished(document: $this->docs['verzoek'], isDecision: false));
	}//end testTheResidentPortalNeverShowsIt()

}//end class
