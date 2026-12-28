<?php

/**
 * CaseDocumentsService read and no-op tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseDocuments\CorrespondentWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectMetadataNormaliser;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectStatusLifecycle;
use OCA\Dossiq\Service\CaseDocumentsService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The dossier listing, the system count, one document, and an edit that changes nothing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocumentsService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DossierRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\UploadedDocumentWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\InformatieobjectStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseDocumentsServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The status lifecycle.
	 *
	 * @var InformatieobjectStatusLifecycle&MockObject
	 */
	private InformatieobjectStatusLifecycle $lifecycle;

	/**
	 * The normaliser.
	 *
	 * @var InformatieobjectMetadataNormaliser&MockObject
	 */
	private InformatieobjectMetadataNormaliser $normaliser;

	/**
	 * The correspondents.
	 *
	 * @var CorrespondentWriter&MockObject
	 */
	private CorrespondentWriter $correspondents;

	/**
	 * The service over a register with one join and one document for case-1.
	 *
	 * @return CaseDocumentsService The service.
	 */
	private function service(): CaseDocumentsService {
		$this->objects = new class {
			/**
			 * The searches: query and scope.
			 *
			 * @var array<int, array{0: array<string, mixed>, 1: array<string, mixed>}>
			 */
			public array $searches = [];

			/**
			 * The rows of a search.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope The scope.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				$this->searches[] = [$query, $scope];
				if (isset($query['_ids']) === true) {
					return [['id' => 'io-1', 'informatieobjecttype' => 'besluit', 'titel' => 'Besluit']];
				}

				return [['informatieobject' => 'io-1'], ['informatieobject' => '']];
			}

			/**
			 * One document.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options Ignored.
			 *
			 * @return array<string, mixed>|null The document.
			 */
			public function find(string $id, mixed $options = null): ?array {
				return ['id' => $id, 'titel' => 'Besluit'];
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$config = ['register' => '1', 'dossier_zaakinformatieobject_schema' => '2', 'dossier_informatieobject_schema' => '3'];
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		$this->lifecycle      = $this->createMock(originalClassName: InformatieobjectStatusLifecycle::class);
		$this->normaliser     = $this->createMock(originalClassName: InformatieobjectMetadataNormaliser::class);
		$this->correspondents = $this->createMock(originalClassName: CorrespondentWriter::class);

		return new CaseDocumentsService(
			settingsService: $settings,
			statusLifecycle: $this->lifecycle,
			normaliser: $this->normaliser,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			recordStore: $this->createMock(originalClassName: DocumentRecordStore::class),
			correspondents: $this->correspondents,
		);
	}//end service()

	/**
	 * The dossier lists the case's documents grouped by type, as described by the correspondents.
	 *
	 * @return void
	 */
	public function testTheDossierIsGroupedByType(): void {
		$service = $this->service();
		$this->correspondents->expects($this->once())->method('describeAll')
			->with('case-1', [['id' => 'io-1', 'informatieobjecttype' => 'besluit', 'titel' => 'Besluit']], 'party-1')
			->willReturnCallback(static fn (string $caseId, array $documents, string $correspondent): array => $documents);

		$dossier = $service->getDossierForCase(caseId: 'case-1', correspondent: 'party-1');

		self::assertSame(expected: 1, actual: $dossier['total']);
		$group = ['informatieobjecttype' => 'besluit', 'count' => 1, 'documents' => $dossier['informatieobjecten']];
		self::assertSame(expected: [$group], actual: $dossier['groups']);
		self::assertSame(expected: [], actual: $this->objects->searches[0][1], message: 'read as the caller');
	}//end testTheDossierIsGroupedByType()

	/**
	 * The present documents are read past the caller's rules.
	 *
	 * @return void
	 */
	public function testPresentDocumentsAreReadAsTheSystem(): void {
		$service = $this->service();

		self::assertSame(expected: ['io-1'], actual: array_column($service->presentDocumentsOfCase(caseId: 'case-1'), 'id'));
		self::assertSame(expected: ['_rbac' => false, '_multitenancy' => false], actual: $this->objects->searches[0][1]);
	}//end testPresentDocumentsAreReadAsTheSystem()

	/**
	 * One document is read by id; an edit that changes nothing writes nothing.
	 *
	 * @return void
	 */
	public function testOneDocumentAndAnEmptyEdit(): void {
		$service = $this->service();
		self::assertSame(expected: ['id' => 'io-1', 'titel' => 'Besluit'], actual: $service->getInformatieobject(infoObjectId: 'io-1'));

		$this->lifecycle->method('requireEditable')->willReturnArgument(0);
		$this->normaliser->method('editableFields')->with(['unknown' => 'x'])->willReturn([]);
		$this->correspondents->method('applyEdit')->willReturn([]);

		$updated = $service->updateMetadata(infoObjectId: 'io-1', metadata: ['unknown' => 'x']);
		self::assertSame(expected: ['id' => 'io-1', 'updated' => false], actual: $updated);
	}//end testOneDocumentAndAnEmptyEdit()
}//end class
