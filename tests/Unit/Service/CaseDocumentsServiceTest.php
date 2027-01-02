<?php

/**
 * CaseDocumentsService Unit Tests
 *
 * Covers the ZGW DRC dossier orchestrator: upload (informatieobject + join +
 * SHA-256 integrity hash), link dedup, unlink (preserves document), status
 * lifecycle (forward-only, lock on definitief, reverse rejected), bulk status,
 * dossier grouping by type, metadata update immutability on definitief, and
 * default-classification resolution.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T02
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Dossiq\Service\CaseDocuments\DocumentAccessExceptionRule;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectMetadataNormaliser;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectStatusLifecycle;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\ZgwDocumentService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * ObjectService stub matching the named-arg signatures used by CaseDocumentsService.
 */
interface DossierObjectServiceStub {

	/**
	 * Search by slug.
	 *
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 * @param array $filters Filters.
	 *
	 * @return array
	 */
	public function searchObjectsBySlug(string $register, string $schema, array $filters): array;

	/**
	 * Search by numeric @self.
	 *
	 * @param array $query Query payload.
	 *
	 * @return array
	 */
	public function searchObjects(array $query): array;

	/**
	 * Validate a sample without saving it.
	 *
	 * @param array      $object   The sample.
	 * @param string|int $register Register slug.
	 * @param string|int $schema   Schema slug.
	 * @param string|null $id      The object the sample updates.
	 *
	 * @return object The verdict, carrying `errors`.
	 */
	public function validateObject(array $object, string|int $register, string|int $schema, ?string $id = null): object;

	/**
	 * Find one object.
	 *
	 * @param string $id Id.
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 *
	 * @return array
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Save an object.
	 *
	 * @param array $object Payload.
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 * @param string $uuid Optional uuid for update.
	 *
	 * @return object
	 */
	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object;

	/**
	 * Delete an object.
	 *
	 * @param string $uuid Uuid.
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 *
	 * @return void
	 */
	public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): void;
}//end interface

/**
 * Unit tests for CaseDocumentsService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocumentsService::class)]
#[UsesClass(\OCA\Dossiq\Service\DocumentUpload::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\InformatieobjectMetadataNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DeclaredClassificationLevels::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\InformatieobjectStatusLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CasePartyIndex::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentStatusMove::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\StoredDocument::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DossierRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\UploadedDocumentWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\InformatieobjectStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\UploadedDocumentProfile::class)]
class CaseDocumentsServiceTest extends TestCase {

	/**
	 * Mocked settings service.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Mocked document service.
	 *
	 * @var ZgwDocumentService
	 */
	private ZgwDocumentService $documents;

	/**
	 * Service under test.
	 *
	 * @var CaseDocumentsService
	 */
	private CaseDocumentsService $service;

	/**
	 * The file service stub: `addFile` on the case, answering a file id.
	 *
	 * @var object
	 */
	private object $files;

	/**
	 * Set up fixtures with all dossier config keys mapped.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(SettingsService::class);
		$this->documents = $this->createMock(ZgwDocumentService::class);
		$this->files = new class {
			/** @var int The file id the next addFile answers. */
			public int $fileId = 4711;

			/** @var \Closure(int): File Builds the stored file openregister answers. */
			public \Closure $fileWithId;

			/** @var array<int, array<string, mixed>> Every addFile asked. */
			public array $added = [];

			/**
			 * @param mixed $objectEntity The object the file is attached to.
			 * @param string $fileName The file name.
			 * @param mixed $content The bytes.
			 * @param bool $share Whether to share.
			 * @param array<int, string> $tags Tags.
			 * @param mixed $_schema Unused.
			 * @param mixed $_register Unused.
			 * @param mixed $registerId The register.
			 *
			 * @return object The stored file, as openregister's FileService answers.
			 */
			public function addFile(FileTarget $target, FileUpload $upload): object {
				$objectEntity = $target->object;
				$fileName = $upload->fileName;
				$content = $upload->content;
				$share = $upload->share;
				$tags = $upload->tags;
				$registerId = $target->registerId;
				$this->added[] = ['object' => $objectEntity, 'fileName' => $fileName, 'content' => $content, 'register' => $registerId];
				return ($this->fileWithId)($this->fileId);
			}
		};		$this->files->fileWithId = function (int $id): File {
			$file = $this->createMock(File::class);
			$file->method('getId')->willReturn($id);
			return $file;
		};

		$this->settings->method('getFileService')->willReturn($this->files);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = '') {
				$map = [
					'register' => 'dossiq',
					'dossier_informatieobject_schema' => 'informatieobject',
					'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject',
					'dossier_besluitinformatieobject_schema' => 'besluitinformatieobject',
					'dossier_informatieobjecttype_schema' => 'informatieobjecttype',
				];
				return ($map[$key] ?? $default);
			}
		);
		// A REAL lifecycle collaborator over the same mocked settings, so the
		// status-transition tests below still exercise the production state
		// machine end to end rather than a mock's canned answers.
		$this->service = new CaseDocumentsService(
			settingsService: $this->settings,
			statusLifecycle: new InformatieobjectStatusLifecycle(
				settingsService: $this->settings,
				logger: $this->createMock(LoggerInterface::class),
			),
			// A REAL normaliser, so the keyword/direction assertions below
			// exercise the production coercion rather than a mock's answers.
			normaliser: new InformatieobjectMetadataNormaliser(),
			recordStore: new DocumentRecordStore(settingsService: $this->settings),
			correspondents: new CorrespondentWriter(
				rules: new DocumentCorrespondents(),
				people: $this->createMock(PersonLinkReader::class),
				settingsService: $this->settings,
				store: new DocumentRecordStore(settingsService: $this->settings),
				labels: new DocumentListingLabels(settingsService: $this->settings),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

	}//end setUp()

	/**
	 * Build a saveObject return object exposing getUuid().
	 *
	 * @param string $uuid The uuid to return.
	 *
	 * @return object
	 */
	private function savedObject(string $uuid): object {
		return new class($uuid) {
			/**
			 * Constructor.
			 *
			 * @param string $uuid The uuid.
			 */
			public function __construct(
				private string $uuid,
			) {
			}

			/**
			 * Return the uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return $this->uuid;
			}
		};
	}//end savedObject()

	/**
	 * uploadDocument throws when OpenRegister is unavailable.
	 *
	 * @return void
	 */
	public function testUploadFailsWithoutObjectService(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');

		$this->service->uploadDocument('case-1', 'a.pdf', 'data', ['informatieobjecttype' => 'iot-1']);

	}//end testUploadFailsWithoutObjectService()

	/**
	 * uploadDocument requires informatieobjecttype.
	 *
	 * @return void
	 */
	public function testUploadRequiresType(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('informatieobjecttype is required');

		$this->service->uploadDocument('case-1', 'a.pdf', 'data', []);

	}//end testUploadRequiresType()

	/**
	 * uploadDocument creates informatieobject + join, stores the binary, hashes content.
	 *
	 * @return void
	 */
	public function testUploadCreatesInformatieobjectAndJoinWithHash(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$content = 'PDF-CONTENT';
		$this->settings->method('getObjectService')->willReturn($os);

		$captured = [];
		$os->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid ?? '';
				$captured[$schema] = $object;
				return $this->savedObject($schema === 'informatieobject' ? 'inf-1' : 'zio-1');
			}
		);

		$this->documents->expects($this->never())->method('storeBase64');

		$result = $this->service->uploadDocument(
			caseId: 'case-1',
			fileName: 'a.pdf',
			content: $content,
			metadata: ['informatieobjecttype' => 'iot-1', 'vertrouwelijkheidaanduiding' => 'intern', 'title' => 'My doc'],
		);

		// documents-live-on-the-case: the file is attached to the CASE.
		$this->assertCount(1, $this->files->added);
		$this->assertSame('case-1', $this->files->added[0]['object']);
		$this->assertSame('a.pdf', $this->files->added[0]['fileName']);
		$this->assertSame($content, $this->files->added[0]['content']);

		$this->assertSame('inf-1', $result['id']);
		$this->assertSame('draft', $result['status']);
		$this->assertSame('intern', $result['vertrouwelijkheidaanduiding']);
		$this->assertSame(hash('sha256', $content), $result['integrity']['value']);
		$this->assertSame('sha256', $result['integrity']['algorithm']);

		// Both schemas were written.
		$this->assertArrayHasKey('informatieobject', $captured);
		$this->assertArrayHasKey('zaakinformatieobject', $captured);
		$this->assertSame('case-1', $captured['zaakinformatieobject']['case']);
		$this->assertSame('inf-1', $captured['zaakinformatieobject']['informatieobject']);

	}//end testUploadCreatesInformatieobjectAndJoinWithHash()

	/**
	 * uploadDocument rejects a classification less restrictive than the type default.
	 *
	 * @return void
	 */
	public function testUploadRejectsLessRestrictiveClassification(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		// Type default is 'geheim'; user requests 'openbaar' (less restrictive): OpenRegister's floor refuses it.
		$os->method('find')->willReturn(['id' => 'iot-1', 'vertrouwelijkheidaanduiding' => 'geheim']);
		$os->method('validateObject')->willReturn(
			(object)['errors' => [['property' => 'vertrouwelijkheidaanduiding', 'message' => 'below the floor', 'rule' => 'classification-floor']]]
		);
		$os->expects($this->never())->method('saveObject');

		$this->expectException(\InvalidArgumentException::class);

		$this->service->uploadDocument(
			caseId: 'case-1',
			fileName: 'a.pdf',
			content: 'data',
			metadata: ['informatieobjecttype' => 'iot-1', 'vertrouwelijkheidaanduiding' => 'openbaar'],
		);

	}//end testUploadRejectsLessRestrictiveClassification()

	/**
	 * linkExistingInformatieobject deduplicates an existing join.
	 *
	 * @return void
	 */
	public function testLinkExistingDeduplicates(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$os->method('searchObjectsBySlug')->willReturn([['id' => 'zio-existing']]);
		$os->expects($this->never())->method('saveObject');

		$result = $this->service->linkExistingInformatieobject('case-2', 'inf-1');

		$this->assertSame('zio-existing', $result['id']);
		$this->assertTrue($result['duplicated']);

	}//end testLinkExistingDeduplicates()

	/**
	 * linkExistingInformatieobject creates a join when none exists.
	 *
	 * @return void
	 */
	public function testLinkExistingCreatesJoin(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$os->method('searchObjectsBySlug')->willReturn([]);
		$os->expects($this->once())->method('saveObject')->willReturn($this->savedObject('zio-new'));

		$result = $this->service->linkExistingInformatieobject('case-2', 'inf-1');

		$this->assertSame('zio-new', $result['id']);
		$this->assertSame('inf-1', $result['informatieobject']);

	}//end testLinkExistingCreatesJoin()

	/**
	 * unlinkInformatieobject deletes only the join records.
	 *
	 * @return void
	 */
	public function testUnlinkDeletesOnlyJoins(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$os->method('searchObjectsBySlug')->willReturn([['id' => 'zio-1'], ['id' => 'zio-2']]);
		$os->expects($this->exactly(2))->method('deleteObject');

		$this->assertTrue($this->service->unlinkInformatieobject('case-1', 'inf-1'));

	}//end testUnlinkDeletesOnlyJoins()

	/**
	 * isTransitionAllowed enforces a forward-only lifecycle.
	 *
	 * @return void
	 */
	public function testTransitionRules(): void {
		$this->assertTrue($this->service->isTransitionAllowed('draft', 'final'));
		$this->assertTrue($this->service->isTransitionAllowed('final', 'archived'));
		$this->assertFalse($this->service->isTransitionAllowed('final', 'draft'));
		$this->assertFalse($this->service->isTransitionAllowed('archived', 'final'));
		$this->assertFalse($this->service->isTransitionAllowed('draft', 'archived'));
		$this->assertFalse($this->service->isTransitionAllowed('draft', 'draft'));

	}//end testTransitionRules()

	/**
	 * transitionStatus concept->definitief sets vergrendeldOp.
	 *
	 * @return void
	 */
	public function testTransitionToDefinitiefLocks(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturn(['id' => 'inf-1', 'status' => 'draft']);

		$captured = null;
		$os->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured) {
				$captured = $object;
				return $this->savedObject('inf-1');
			}
		);

		$result = $this->service->transitionStatus('inf-1', 'final');

		$this->assertSame('final', $result['status']);
		$this->assertArrayHasKey('lockedOn', $result);
		$this->assertArrayHasKey('lockedOn', (array)$captured);

	}//end testTransitionToDefinitiefLocks()

	/**
	 * transitionStatus rejects a reverse transition with InvalidArgumentException.
	 *
	 * @return void
	 */
	public function testReverseTransitionRejected(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturn(['id' => 'inf-1', 'status' => 'final']);

		$this->expectException(\InvalidArgumentException::class);
		$this->service->transitionStatus('inf-1', 'draft');

	}//end testReverseTransitionRejected()

	/**
	 * transitionStatus rejects an unknown status.
	 *
	 * @return void
	 */
	public function testInvalidStatusRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid status: bogus');
		$this->service->transitionStatus('inf-1', 'bogus');

	}//end testInvalidStatusRejected()

	/**
	 * bulkTransitionStatus returns per-id success/failure.
	 *
	 * @return void
	 */
	public function testBulkTransitionReportsPerId(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturnCallback(
			static function (string $id) {
				// inf-bad is already definitief so concept->? path; we request definitief.
				if ($id === 'inf-bad') {
					return ['id' => $id, 'status' => 'final'];
				}
				return ['id' => $id, 'status' => 'draft'];
			}
		);
		$os->method('saveObject')->willReturn($this->savedObject('x'));

		$results = $this->service->bulkTransitionStatus(['inf-ok', 'inf-bad'], 'final');

		$this->assertTrue($results[0]['success']);
		$this->assertFalse($results[1]['success']);
		$this->assertArrayHasKey('error', $results[1]);

	}//end testBulkTransitionReportsPerId()

	/**
	 * groupByType groups documents and counts per type.
	 *
	 * @return void
	 */
	public function testGroupByType(): void {
		$docs = [
			['id' => '1', 'informatieobjecttype' => 'Advies'],
			['id' => '2', 'informatieobjecttype' => 'Advies'],
			['id' => '3', 'informatieobjecttype' => 'Aanvraag'],
		];

		$grouped = $this->service->groupByType($docs);

		$this->assertSame(3, $grouped['total']);
		$this->assertCount(2, $grouped['groups']);
		$byType = [];
		foreach ($grouped['groups'] as $group) {
			$byType[$group['informatieobjecttype']] = $group['count'];
		}

		$this->assertSame(2, $byType['Advies']);
		$this->assertSame(1, $byType['Aanvraag']);

	}//end testGroupByType()

	/**
	 * updateMetadata rejects mutation of a definitief document (HTTP 409 mapping).
	 *
	 * @return void
	 */
	public function testUpdateMetadataRejectsDefinitief(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturn(['id' => 'inf-1', 'status' => 'final']);

		$this->expectException(\DomainException::class);
		$this->service->updateMetadata('inf-1', ['title' => 'New']);

	}//end testUpdateMetadataRejectsDefinitief()

	/**
	 * resolveDefaultClassification reads the type's default and falls back to intern.
	 *
	 * @return void
	 */
	public function testResolveDefaultClassification(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturn(['id' => 'iot-1', 'vertrouwelijkheidaanduiding' => 'zaakvertrouwelijk']);

		$this->assertSame('zaakvertrouwelijk', $this->service->resolveDefaultClassification('iot-1'));

	}//end testResolveDefaultClassification()

	/**
	 * Capture the informatieobject one upload writes.
	 *
	 * @param array<string, mixed> $metadata The upload metadata.
	 *
	 * @return array<string, mixed> The written informatieobject.
	 */
	private function uploadAndCapture(array $metadata): array {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$captured = [];
		$os->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid ?? '';
				$captured[$schema] = $object;

				return $this->savedObject($schema === 'informatieobject' ? 'inf-1' : 'zio-1');
			}
		);

		$this->service->uploadDocument(
			'case-1',
			'a.pdf',
			'PDF',
			array_merge(['informatieobjecttype' => 'iot-1'], $metadata)
		);

		return $captured['informatieobject'];
	}//end uploadAndCapture()

	/**
	 * REQ-ZAK-012: the keywords typed on upload reach the informatieobject.
	 *
	 * @return void
	 */
	public function testUploadStoresTheKeywords(): void {
		$written = $this->uploadAndCapture(['keywords' => ['bezwaar', 'bouwtekening']]);

		$this->assertSame(['bezwaar', 'bouwtekening'], $written['keywords']);

	}//end testUploadStoresTheKeywords()

	/**
	 * A keyword list is trimmed, deduplicated and capped at the schema length.
	 *
	 * A single over-long keyword would otherwise fail the whole save, and the
	 * person who typed it would see a failed upload rather than a short tag.
	 *
	 * @return void
	 */
	public function testUploadNormalisesTheKeywords(): void {
		$long = str_repeat('a', 80);
		$written = $this->uploadAndCapture([
			'keywords' => [' bezwaar ', 'bezwaar', '', '   ', null, ['x'], $long],
		]);

		$this->assertSame(['bezwaar', str_repeat('a', 64)], $written['keywords']);

	}//end testUploadNormalisesTheKeywords()

	/**
	 * REQ-ZAK-013: the chosen direction reaches the informatieobject.
	 *
	 * @return void
	 */
	public function testUploadStoresTheChosenDirection(): void {
		$written = $this->uploadAndCapture(['direction' => 'incoming']);

		$this->assertSame('incoming', $written['direction']);

	}//end testUploadStoresTheChosenDirection()

	/**
	 * An upload naming no direction, or one outside the enum, reads as internal.
	 *
	 * @return void
	 */
	public function testUploadDefaultsTheDirectionToInternal(): void {
		$written = $this->uploadAndCapture([]);

		$this->assertSame('internal', $written['direction']);
		$this->assertSame([], $written['keywords']);

	}//end testUploadDefaultsTheDirectionToInternal()

	/**
	 * A direction outside the enum reads as internal rather than failing the
	 * upload: the direction is a label, and refusing the save would throw the
	 * uploaded file away with it.
	 *
	 * @return void
	 */
	public function testUploadCoercesAnUnknownDirection(): void {
		$this->assertSame(
			'internal',
			$this->uploadAndCapture(['direction' => 'sideways'])['direction']
		);

	}//end testUploadCoercesAnUnknownDirection()

	/**
	 * updateMetadata carries the two new fields, normalised like an upload.
	 *
	 * The allowlist is the whole guard here: a field missing from it is
	 * silently dropped, and the edit reads as a successful no-op.
	 *
	 * @return void
	 */
	public function testUpdateMetadataCarriesKeywordsAndDirection(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$os->method('find')->willReturn(['id' => 'inf-1', 'status' => 'draft']);

		$captured = [];
		$os->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$captured) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid ?? '';
				$captured = $object;

				return $this->savedObject('inf-1');
			}
		);

		$this->service->updateMetadata(
			'inf-1',
			['keywords' => [' bezwaar ', 'bezwaar'], 'direction' => 'outgoing']
		);

		$this->assertSame(['bezwaar'], $captured['keywords']);
		$this->assertSame('outgoing', $captured['direction']);

	}//end testUpdateMetadataCarriesKeywordsAndDirection()

	/**
	 * The upload stamps the Nextcloud file id onto the informatieobject.
	 *
	 * VersionHistoryPanel returns EARLY when `fileId` is absent and renders
	 * "No previous versions", so a document with no id has a Versions action
	 * that looks correct and asks the versions API nothing.
	 *
	 * @return void
	 */
	public function testTheUploadStampsTheFileIdOntoTheDocument(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);

		$writes = [];
		$os->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$writes) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid ?? '';
				$writes[] = ['schema' => $schema, 'uuid' => $uuid, 'object' => $object];

				return $this->savedObject($schema === 'informatieobject' ? 'inf-1' : 'zio-1');
			}
		);

		$this->service->uploadDocument('case-1', 'a.pdf', 'PDF', ['informatieobjecttype' => 'iot-1']);

		$stamp = array_values(
			array_filter($writes, static fn (array $w): bool => $w['schema'] === 'informatieobject')
		);
		$this->assertCount(1, $stamp, 'one write carries the document, file id included');
		$this->assertSame(4711, $stamp[0]['object']['fileId']);

		// AND IT MUST STILL BE A WHOLE DOCUMENT. This assertion used to read
		// `assertSame(['fileId' => 4711], ...)`, which pinned the defect
		// instead of the behaviour: `saveObject()` REPLACES, so a one-key
		// write threw the rest of the record away and OpenRegister refused it
		// for the four properties its schema requires. The upload then
		// reported failure per file behind a 201, and the Documents tab stayed
		// empty with nothing said anywhere.
		foreach (['title', 'fileName', 'vertrouwelijkheidaanduiding', 'informatieobjecttype'] as $required) {
			$this->assertArrayHasKey(
				$required,
				$stamp[0]['object'],
				sprintf('the file-id write must carry %s, or the schema refuses it', $required)
			);
			$this->assertNotSame('', (string)$stamp[0]['object'][$required]);
		}

	}//end testTheUploadStampsTheFileIdOntoTheDocument()

	/**
	 * A file id that cannot be read back does not lose the upload.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileIdStillLeavesTheDocumentFiled(): void {
		$os = $this->createMock(DossierObjectServiceStub::class);
		$this->settings->method('getObjectService')->willReturn($os);
		$this->files->fileId = 0;

		$schemas = [];
		$os->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$schemas) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid ?? '';
				$schemas[] = $schema;

				return $this->savedObject($schema === 'informatieobject' ? 'inf-1' : 'zio-1');
			}
		);

		$result = $this->service->uploadDocument(
			'case-1',
			'a.pdf',
			'PDF',
			['informatieobjecttype' => 'iot-1']
		);

		$this->assertSame('inf-1', $result['id']);
		$this->assertContains('zaakinformatieobject', $schemas, 'the join is still written');

	}//end testAnUnreadableFileIdStillLeavesTheDocumentFiled()

	/**
	 * The direction vocabulary matches the enum the register fragment ships.
	 *
	 * @return void
	 */
	public function testTheDirectionVocabularyMatchesTheRegisterFragment(): void {
		$fragment = json_decode(
			(string)file_get_contents(
				__DIR__ . '/../../../lib/Settings/register.d/70-documents-of-the-case.json'
			),
			true
		);
		$declared = $fragment['components']['schemas']['informatieobject']['properties']['direction'];

		$this->assertSame($declared['enum'], CaseDocumentsService::DIRECTIONS);
		$this->assertSame($declared['default'], CaseDocumentsService::DEFAULT_DIRECTION);
		$this->assertSame(
			$fragment['components']['schemas']['informatieobject']['properties']['keywords']['items']['maxLength'],
			CaseDocumentsService::KEYWORD_MAX_LENGTH
		);

	}//end testTheDirectionVocabularyMatchesTheRegisterFragment()
}//end class
