<?php

/**
 * Own tests for the four document helpers split out of DrcController
 *
 * DrcChunkedUpload, DrcDocumentCreate, DrcDocumentRemoval and DrcDocumentDownload
 * keep the behaviour the controller had; the controller suites pin it through
 * the routes. These pin each helper on its own.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DocumentReferenceRules;
use OCA\Dossiq\Controller\Support\DrcChunkedUpload;
use OCA\Dossiq\Controller\Support\DrcDocumentCreate;
use OCA\Dossiq\Controller\Support\DrcDocumentDownload;
use OCA\Dossiq\Controller\Support\DrcDocumentRemoval;
use OCA\Dossiq\Service\ZgwDocumentService;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;

/**
 * Each document helper on its own.
 *
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcChunkedUpload::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentCreate::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentRemoval::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DrcDocumentDownload::class)]
#[UsesClass(\OCA\Dossiq\Service\ZgwWriteCheck::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
class DrcDocumentHelpersTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * A 25 MB upload is three parts of at most 10 MB, listed with their size and address.
	 *
	 * @return void
	 */
	public function testAnUploadInPartsListsEachPartWithItsSize(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://example.test/documenten/api/v1/bestandsdelen');
		$upload = $this->upload(zgw: $zgw);

		$fileSize = 25 * 1024 * 1024;
		$marker = json_decode(json: $upload->pendingFileParts(fileSize: $fileSize), associative: true);
		self::assertSame(
			expected: ['pending' => true, 'totalParts' => 3, 'chunkSize' => 10485760, 'fileSize' => $fileSize],
			actual: $marker
		);

		$parts = $upload->pendingBestandsdelen(objectData: ['fileParts' => json_encode(value: $marker)], uuid: 'doc-1', fileSize: 0);
		self::assertSame(expected: [10485760, 10485760, 5242880], actual: array_column(array: $parts, column_key: 'size'));
		self::assertSame(expected: 'https://example.test/documenten/api/v1/bestandsdelen/doc-1?volgnummer=3', actual: $parts[2]['url']);
		self::assertSame(expected: [], actual: $upload->pendingBestandsdelen(objectData: ['fileParts' => ''], uuid: 'doc-1', fileSize: 10));
	}//end testAnUploadInPartsListsEachPartWithItsSize()

	/**
	 * A create the rules refuse answers their error at their status and saves nothing.
	 *
	 * @return void
	 */
	public function testACreateTheRulesRefuseAnswersTheirError(): void {
		$rules = $this->createMock(originalClassName: ZgwBusinessRulesService::class);
		$rules->method('validate')->willReturn(['valid' => false, 'status' => Http::STATUS_BAD_REQUEST]);
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->partsOf($zgw)->method('body')->willReturn(['titel' => 'x']);
		$this->resourcesOf($zgw)->method('rules')->willReturn($rules);
		$this->answersOf($zgw)->method('validationError')->willReturn(['code' => 'invalid']);
		$this->notificationsOf($zgw)->expects($this->never())->method('publish');

		$create = new DrcDocumentCreate(
			zgwService: $zgw,
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			request: $this->createMock(originalClassName: IRequest::class),
			objects: new MappedObjectCalls(),
			chunkedUpload: $this->upload(zgw: $zgw),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
		$response = $create->create(resource: 'enkelvoudiginformatieobjecten', mappingConfig: []);

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: ['code' => 'invalid'], actual: $response->getData());
	}//end testACreateTheRulesRefuseAnswersTheirError()

	/**
	 * A delete the ZGW service does not carry out leaves the document's usage rights and files alone.
	 *
	 * @return void
	 */
	public function testADeleteThatDidNotHappenCleansNothingUp(): void {
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$this->bridgeOf($zgw)->method('objectService')->willReturn(null);
		$this->resourcesOf($zgw)->method('destroy')->willReturn(new JSONResponse(data: ['detail' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND));
		$documents = $this->createMock(originalClassName: ZgwDocumentService::class);
		$documents->expects($this->never())->method($this->anything());
		$objects = new MappedObjectCalls();
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$removal = new DrcDocumentRemoval(
			zgwService: $zgw,
			documents: $documents,
			request: $this->createMock(originalClassName: IRequest::class),
			referenceRules: new DocumentReferenceRules(
				zgwService: $zgw,
				l10n: $l10n,
				objects: $objects,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				openRegister: $this->bridgeOf($zgw)
			),
			objects: $objects,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $removal->destroyGebruiksrecht(uuid: 'gr-1')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $removal->destroyEio(uuid: 'doc-1')->getStatus());
	}//end testADeleteThatDidNotHappenCleansNothingUp()

	/**
	 * Without a document mapping the download answers 404 and reads nothing.
	 *
	 * @return void
	 */
	public function testADownloadWithoutAMappingIsNotFound(): void {
		$mappings = $this->createMock(originalClassName: ZgwMappingService::class);
		$mappings->method('getMapping')->willReturn(null);
		$zgw = $this->createMock(originalClassName: ZgwService::class);
		$documents = $this->createMock(originalClassName: ZgwDocumentService::class);
		$documents->expects($this->never())->method($this->anything());
		$download = new DrcDocumentDownload(
			zgwService: $zgw,
			documents: $documents,
			l10n: $this->createMock(originalClassName: IL10N::class),
			objects: new MappedObjectCalls(),
			mappings: $mappings,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);

		$response = $download->download(uuid: 'doc-1');

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		self::assertSame(expected: ['detail' => 'Document mapping not configured'], actual: $response->getData());
	}//end testADownloadWithoutAMappingIsNotFound()

	/**
	 * The upload helper over a ZGW service.
	 *
	 * @param ZgwService $zgw The ZGW service.
	 *
	 * @return DrcChunkedUpload
	 */
	private function upload(ZgwService $zgw): DrcChunkedUpload {
		return new DrcChunkedUpload(
			zgwService: $zgw,
			documents: $this->createMock(originalClassName: ZgwDocumentService::class),
			request: $this->createMock(originalClassName: IRequest::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			objects: new MappedObjectCalls(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end upload()
}//end class
