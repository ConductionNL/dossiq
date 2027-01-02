<?php

/**
 * CaseDocumentsDownloadController failure-path and download tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseDocumentsDownloadController;
use OCA\Dossiq\Http\RangeStreamResponse;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DossierZipExporterInterface;
use OCA\Dossiq\Kernel\Contracts\InformatieobjectReaderInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the branches the contract and guard tests leave out.
 *
 * @covers \OCA\Dossiq\Controller\CaseDocumentsDownloadController
 */
class CaseDocumentsDownloadControllerCoverageTest extends TestCase {

	/**
	 * The informatieobject reader.
	 *
	 * @var InformatieobjectReaderInterface&MockObject
	 */
	private InformatieobjectReaderInterface&MockObject $reader;

	/**
	 * The ZIP exporter.
	 *
	 * @var DossierZipExporterInterface&MockObject
	 */
	private DossierZipExporterInterface&MockObject $zip;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(InformatieobjectReaderInterface::class);
		$this->zip = $this->createMock(DossierZipExporterInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller, with a caller who may read every case.
	 *
	 * @param boolean $signedIn Whether a user is signed in.
	 *
	 * @return CaseDocumentsDownloadController
	 */
	private function controller(bool $signedIn = true): CaseDocumentsDownloadController {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
		}

		$this->session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);
		$guard = $this->createMock(CaseAccessQuestionInterface::class);
		$guard->method('allowsRead')->willReturn(true);

		return new CaseDocumentsDownloadController(
			appName: 'dossiq',
			request: $request,
			reader: $this->reader,
			zipExporter: $this->zip,
			userSession: $this->session,
			logger: $this->logger,
			caseAccessGuard: $guard,
		);
	}//end controller()

	/**
	 * An anonymous ZIP download is refused before anything is collected.
	 *
	 * @return void
	 */
	public function testAnonymousZipIsUnauthorized(): void {
		$this->zip->expects($this->never())->method('collectDocuments');

		$response = $this->controller(signedIn: false)->downloadZip(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnonymousZipIsUnauthorized()

	/**
	 * Documents that cannot be collected answer 503 with the reason.
	 *
	 * @return void
	 */
	public function testUncollectableDocumentsAnswer503(): void {
		$this->zip->method('collectDocuments')->willThrowException(new RuntimeException('OpenRegister unavailable'));
		$this->zip->expects($this->never())->method('buildZipData');

		$response = $this->controller()->downloadZip(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'OpenRegister unavailable'], actual: $response->getData());
	}//end testUncollectableDocumentsAnswer503()

	/**
	 * A ZIP that cannot be built answers 500 and logs the cause.
	 *
	 * @return void
	 */
	public function testFailingZipBuildAnswers500(): void {
		$this->zip->method('collectDocuments')->with('case-1', [])->willReturn([['id' => 'd1']]);
		$this->zip->method('buildZipData')->with([['id' => 'd1']], false)->willThrowException(new \Error('zip ext missing'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq dossier ZIP build failed: zip ext missing');

		$response = $this->controller()->downloadZip(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'ZIP export failed'], actual: $response->getData());
	}//end testFailingZipBuildAnswers500()

	/**
	 * A readable file downloads with its own name and format.
	 *
	 * @return void
	 */
	public function testReadableFileDownloads(): void {
		$this->reader->method('loadReadable')->with('io-1')->willReturn(['fileName' => 'besluit.pdf', 'format' => 'application/pdf']);
		$this->reader->expects($this->once())->method('contentFor')->with('io-1', 'besluit.pdf')->willReturn('%PDF-1.7');

		$response = $this->controller()->downloadFile(register: 'r', schema: 's', objectId: 'io-1', fileId: 7);

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: '%PDF-1.7', actual: $response->render());
		$this->assertSame(expected: 'application/pdf', actual: $response->getHeaders()['Content-Type']);
		$this->assertStringContainsString(needle: 'besluit.pdf', haystack: $response->getHeaders()['Content-Disposition']);
	}//end testReadableFileDownloads()

	/**
	 * A file without a stored name or format downloads as a generic binary document.
	 *
	 * @return void
	 */
	public function testUnnamedFileDownloadsAsBinary(): void {
		$this->reader->method('loadReadable')->willReturn([]);
		$this->reader->expects($this->once())->method('contentFor')->with('io-2', 'document')->willReturn('bytes');

		$response = $this->controller()->downloadFile(register: 'r', schema: 's', objectId: 'io-2', fileId: 8);

		$this->assertSame(expected: 'application/octet-stream', actual: $response->getHeaders()['Content-Type']);
	}//end testUnnamedFileDownloadsAsBinary()

	/**
	 * The ZGW download reads the same document the same way: an unnamed one streams as a generic binary document.
	 *
	 * @return void
	 */
	public function testUnnamedZgwDocumentStreamsAsBinary(): void {
		$this->reader->method('loadReadable')->with('io-3')->willReturn([]);
		$this->reader->expects($this->once())->method('contentFor')->with('io-3', 'document')->willReturn('bytes');

		$response = $this->controller()->downloadZgwDocumenten(uuid: 'io-3');

		$this->assertInstanceOf(expected: RangeStreamResponse::class, actual: $response);
		$this->assertSame(expected: 'bytes', actual: $response->render());
		$this->assertSame(expected: 'application/octet-stream', actual: $response->getHeaders()['Content-Type']);
	}//end testUnnamedZgwDocumentStreamsAsBinary()

	/**
	 * A ZGW document whose file is gone answers 404, as the plain download does.
	 *
	 * @return void
	 */
	public function testMissingZgwFileAnswers404(): void {
		$this->reader->method('loadReadable')->willReturn(['fileName' => 'besluit.pdf']);
		$this->reader->method('contentFor')->willReturn(null);

		$response = $this->controller()->downloadZgwDocumenten(uuid: 'io-4');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'File not found'], actual: $response->getData());
	}//end testMissingZgwFileAnswers404()
}//end class
