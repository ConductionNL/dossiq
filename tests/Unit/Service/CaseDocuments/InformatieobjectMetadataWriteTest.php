<?php

/**
 * CaseDocumentsService::updateMetadata() against an object service that replaces.
 *
 * The same defect as the status transition, one method over: the metadata
 * edit saved only the fields it changed, with the document's uuid. OpenRegister
 * replaces on that save, so an edit to the title alone dropped the file name,
 * the confidentiality and the document type, and the schema refused it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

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
use OCA\Dossiq\Tests\Unit\Fixtures\PatchingObjectService;
use OCA\Dossiq\Tests\Unit\Fixtures\ReplacingObjectService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A metadata edit keeps the rest of the document.
 */
#[UsesClass(\OCA\Dossiq\Service\DocumentUpload::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\InformatieobjectMetadataNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\InformatieobjectStatusLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentListingLabels::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentCorrespondents::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CasePartyIndex::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DossierRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\UploadedDocumentWriter::class)]
#[CoversClass(\OCA\Dossiq\Service\CaseDocumentsService::class)]
class InformatieobjectMetadataWriteTest extends TestCase {

	/**
	 * A document as the upload stores it.
	 *
	 * @var array<string, mixed>
	 */
	private const DOCUMENT = [
		'title' => 'Aanvraagformulier',
		'fileName' => 'aanvraag.pdf',
		'vertrouwelijkheidaanduiding' => 'zaakvertrouwelijk',
		'informatieobjecttype' => 'iot-1',
		'auteur' => 'behandelaar',
		'fileId' => 4711,
		'direction' => 'incoming',
		'status' => 'draft',
	];

	/**
	 * The two object-service shapes the service has to work against.
	 *
	 * @return array<string, array{0: class-string<ReplacingObjectService>}>
	 */
	public static function objectServices(): array {
		return [
			'OpenRegister with patchObject' => [PatchingObjectService::class],
			'OpenRegister without patchObject' => [ReplacingObjectService::class],
		];
	}//end objectServices()

	/**
	 * Editing the title changes the title and keeps everything else.
	 *
	 * @param class-string<ReplacingObjectService> $serviceClass The object-service shape.
	 *
	 * @return void
	 */
	#[DataProvider('objectServices')]
	public function testATitleEditKeepsTheRestOfTheDocument(string $serviceClass): void {
		$objectService = $serviceClass::forShippedSchema('informatieobject');
		$objectService->stored['inf-1'] = self::DOCUMENT;

		$result = $this->service(objectService: $objectService)->updateMetadata(
			'inf-1',
			['title' => 'Aanvraagformulier, herzien', 'keywords' => ['bouw']]
		);

		$this->assertTrue($result['updated']);
		$stored = $objectService->stored['inf-1'];
		$this->assertSame('Aanvraagformulier, herzien', $stored['title']);
		$this->assertSame(['bouw'], $stored['keywords']);
		foreach (array_diff_key(self::DOCUMENT, ['title' => true]) as $field => $value) {
			$this->assertSame($value, $stored[$field], sprintf('the metadata edit must keep %s', $field));
		}

	}//end testATitleEditKeepsTheRestOfTheDocument()

	/**
	 * The service under test, over mocked settings and real collaborators.
	 *
	 * @param object $objectService The object service it should reach.
	 *
	 * @return CaseDocumentsService
	 */
	private function service(object $objectService): CaseDocumentsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'dossier_informatieobject_schema' => 'informatieobject',
			][$key] ?? $default
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new CaseDocumentsService(
			$settings,
			new InformatieobjectStatusLifecycle($settings, $logger),
			new InformatieobjectMetadataNormaliser(),
			$logger,
			new DocumentRecordStore(settingsService: $settings),
			new CorrespondentWriter(
				rules: new DocumentCorrespondents(),
				people: $this->createMock(originalClassName: PersonLinkReader::class),
				settingsService: $settings,
				store: new DocumentRecordStore(settingsService: $settings),
				labels: new DocumentListingLabels(settingsService: $settings),
			),
		);

	}//end service()
}//end class
