<?php

/**
 * Informatieobject Reader Test
 *
 * Loading a document behind the clearance guard answers the right error
 * response for each failure, and the reader's pass-throughs reach their
 * collaborator.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\AccessExceptionNames;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader::class)]
class InformatieobjectReaderTest extends TestCase {

	private CaseDocumentsService&MockObject $fileService;

	private ZgwDocumentService&MockObject $documents;

	private IUser&MockObject $user;

	protected function setUp(): void {
		$this->fileService = $this->createMock(CaseDocumentsService::class);
		$this->documents = $this->createMock(ZgwDocumentService::class);
		$this->user = $this->createMock(IUser::class);
	}//end setUp()

	/**
	 * The reader under test.
	 *
	 * @param AccessExceptionNames|null $names The exception names service.
	 *
	 * @return InformatieobjectReader
	 */
	private function reader(?AccessExceptionNames $names = null): InformatieobjectReader {
		return new InformatieobjectReader(
			fileService: $this->fileService,
			documentService: $this->documents,
			exceptionNames: $names,
		);
	}//end reader()

	public function testAReadableDocumentIsReturned(): void {
		$doc = ['id' => 'doc-1', 'vertrouwelijkheidaanduiding' => 'openbaar'];
		$this->fileService->expects(self::once())->method('getInformatieobject')->with('doc-1')->willReturn($doc);

		self::assertSame($doc, $this->reader()->loadReadable('doc-1'));
	}//end testAReadableDocumentIsReturned()

	public function testTheGuardPassesAReadableDocument(): void {
		$this->fileService->method('getInformatieobject')->willReturn(['id' => 'doc-1']);

		self::assertNull($this->reader()->guardReadable('doc-1'));
	}//end testTheGuardPassesAReadableDocument()

	public function testAnUnavailableRegisterAnswers503WithItsMessage(): void {
		$this->fileService->method('getInformatieobject')->willThrowException(new RuntimeException('Register not configured'));

		$response = $this->reader()->loadReadable('doc-1');

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame(['error' => 'Register not configured'], $response->getData());
	}//end testAnUnavailableRegisterAnswers503WithItsMessage()

	public function testAMissingDocumentAnswers404(): void {
		$this->fileService->method('getInformatieobject')->willReturn(null);

		$response = $this->reader()->guardReadable('gone');

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'Informatieobject not found'], $response->getData());
	}//end testAMissingDocumentAnswers404()

	public function testADocumentOpenRegisterHidesFromTheCallerAnswers404(): void {
		// Above the caller's clearance or behind an access exception, the caller's own read finds nothing.
		$this->fileService->expects(self::once())->method('getInformatieobject')->with('secret')->willReturn(null);

		$response = $this->reader()->loadReadable('secret');

		self::assertInstanceOf(JSONResponse::class, $response);
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testADocumentOpenRegisterHidesFromTheCallerAnswers404()

	public function testContentIsReadFromTheStoredFile(): void {
		$this->documents->expects(self::once())->method('getContent')->with('doc-1', 'brief.pdf')->willReturn('%PDF');

		self::assertSame('%PDF', $this->reader()->contentFor('doc-1', 'brief.pdf'));
	}//end testContentIsReadFromTheStoredFile()

	public function testAMissingFileAnswersNullContent(): void {
		$this->documents->method('getContent')->willThrowException(new NotFoundException('gone'));

		self::assertNull($this->reader()->contentFor('doc-1', 'brief.pdf'));
	}//end testAMissingFileAnswersNullContent()

	public function testWithoutTheNamesServiceRowsAreUnchanged(): void {
		self::assertSame([['id' => 'a']], $this->reader()->withAccessExceptionNames([['id' => 'a']]));
	}//end testWithoutTheNamesServiceRowsAreUnchanged()

	public function testExceptionNamesComeFromTheNamesService(): void {
		$names = $this->createMock(AccessExceptionNames::class);
		$names->expects(self::once())->method('withNames')->with([['id' => 'a']])->willReturn([['id' => 'a', 'accessExceptionNames' => ['Alice']]]);

		self::assertSame([['id' => 'a', 'accessExceptionNames' => ['Alice']]], $this->reader($names)->withAccessExceptionNames([['id' => 'a']]));
	}//end testExceptionNamesComeFromTheNamesService()
}//end class
