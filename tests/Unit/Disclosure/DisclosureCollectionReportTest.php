<?php

/**
 * Woo Collection Report Test
 *
 * The collection of a Woo request reported per custodian and per system, with
 * the twelve-candidate reconciliation of REQ-WRC-003, over the real case
 * documents, the real record store, the real assessment service and the real
 * plan service on one in-memory register.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-case-type/spec.md#requirement-the-collection-is-reported-per-custodian-and-system-req-wrc-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Dossiq\Service\RecordTemplate\RecordTemplateReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\MakesCaseReviewerAccess;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Disclosure\DisclosureCollection;
use OCA\Dossiq\Disclosure\DisclosureCorpusRefused;
use OCA\Dossiq\Disclosure\DisclosureSearchPlans;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCorpusRefused::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureSearchPlans::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentAssessments::class)]
#[UsesClass(\OCA\Dossiq\Service\AssessmentBatchTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\PartlyPublicRows::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Review\DisclosureAssessmentValidator::class)]
#[UsesClass(\OCA\Dossiq\Review\OutstandingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseReviewerAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\DisclosureAssessmentLocation::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentBatchWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Disclosure\DisclosureCollection::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseReviewerAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordReaders::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
class DisclosureCollectionReportTest extends TestCase {

	use MakesCaseReviewerAccess;

	private const CASE_ID = '11111111-1111-4111-8111-111111111111';

	private InMemoryRegister $register;

	/**
	 * The collection under test.
	 *
	 * @var DisclosureCollection
	 */
	private DisclosureCollection $collection;

	protected function setUp(): void {
		$this->register = new InMemoryRegister();
		$this->collection = $this->collectionOver(store: $this->register);
		$this->register->seed('wooSearchPlan', 'plan-1', [
			'case' => self::CASE_ID,
			'custodians' => [['name' => 'A'], ['name' => 'B']],
			'systems' => ['files', 'microsoft365'],
			'recordedAt' => '2026-10-01T10:00:00Z',
		]);
	}//end setUp()

	/**
	 * The collection, with its real collaborators, over one store.
	 *
	 * @param object $store The OpenRegister object service double.
	 *
	 * @return DisclosureCollection
	 */
	private function collectionOver(object $store): DisclosureCollection {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'dossier_informatieobject_schema' => 'informatieobject',
				'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject',
				'woo_assessment_schema' => 'wooDocumentAssessment',
				'woo_exclusion_schema' => 'wooExclusion',
				'woo_search_plan_schema' => 'wooSearchPlan',
				'woo_request_configuration_schema' => 'wooRequestConfiguration',
			][$key] ?? $default
		);
		$logger = $this->createMock(LoggerInterface::class);
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $settings,
			rootFolder: $this->createMock(originalClassName: IRootFolder::class),
			logger: $logger
		);

		$access = $this->caseReviewerAccessOver($settings);
		return new DisclosureCollection(
			settingsService: $settings,
			caseDocuments: $caseDocuments,
			store: new DocumentRecordStore(settingsService: $settings),
			assessments: new DocumentAssessments(
				settingsService: $settings,
				userSession: $this->createMock(originalClassName: IUserSession::class),
				logger: $logger,
				caseDocuments: $caseDocuments
			),
			plans: new DisclosureSearchPlans(
				settingsService: $settings,
				templates: $this->createMock(originalClassName: RecordTemplateReader::class),
				access: $access
			),
			provenance: new CaseDocumentProvenance(store: new DocumentRecordStore(settingsService: $settings), caseDocuments: $caseDocuments),
			access: $access,
		);
	}//end collectionOver()

	/**
	 * Put a gathered document on the case.
	 *
	 * @param string $id        The document uuid.
	 * @param string $custodian The plan custodian.
	 * @param int    $bytes     Its size.
	 *
	 * @return void
	 */
	private function document(string $id, string $custodian, int $bytes = 100): void {
		$this->register->seed('informatieobject', $id, [
			'bestandsomvang' => $bytes,
			'provenance' => ['source' => 'files', 'sourceSystem' => 'files', 'custodian' => $custodian],
		]);
		$this->register->seed('zaakinformatieobject', 'join-' . $id, ['case' => self::CASE_ID, 'informatieobject' => $id]);
	}//end document()

	/**
	 * A row by key.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param string                           $key  The name key.
	 *
	 * @return array<string, array<string, mixed>> The rows by name.
	 */
	private function by(array $rows, string $key): array {
		return array_column($rows, null, $key);
	}//end by()

	/**
	 * REQ-WRC-002 "Volumes per custodian".
	 *
	 * @return void
	 */
	public function testVolumesAreSummedPerCustodian(): void {
		foreach (range(1, 5) as $i) {
			$this->document(id: 'doc-' . $i, custodian: 'A', bytes: (100 * $i));
		}

		$report = $this->collection->report(caseId: self::CASE_ID);
		$custodians = $this->by(rows: $report['custodians'], key: 'custodian');

		self::assertSame(5, $custodians['A']['documents']);
		self::assertSame(1500, $custodians['A']['bytes']);
	}//end testVolumesAreSummedPerCustodian()

	public function testAPlannedCustodianWithNothingShowsZero(): void {
		$this->document(id: 'doc-1', custodian: 'A');

		$report = $this->collection->report(caseId: self::CASE_ID);

		self::assertSame(['custodian' => 'B', 'documents' => 0, 'bytes' => 0, 'excluded' => 0], $this->by(rows: $report['custodians'], key: 'custodian')['B']);
		self::assertSame(0, $this->by(rows: $report['systems'], key: 'system')['microsoft365']['documents'], 'a planned system with nothing found shows zero');
		self::assertSame(1, $this->by(rows: $report['systems'], key: 'system')['files']['documents']);
	}//end testAPlannedCustodianWithNothingShowsZero()

	/**
	 * REQ-WRC-003 "What arrived reconciles with what was reviewed": 12 candidates.
	 *
	 * @return void
	 */
	public function testArrivedReconcilesWithReviewedAndExcluded(): void {
		foreach (range(1, 9) as $i) {
			$this->document(id: 'doc-' . $i, custodian: 'A');
		}

		$this->collection->record(caseId: self::CASE_ID, fields: ['source' => 'files', 'fileName' => 'copy-1.pdf', 'reason' => 'duplicate', 'duplicateOf' => 'doc-1', 'custodian' => 'A']);
		$this->collection->record(caseId: self::CASE_ID, fields: ['source' => 'files', 'fileName' => 'copy-2.pdf', 'reason' => 'duplicate', 'duplicateOf' => 'doc-2', 'custodian' => 'A']);
		$this->collection->record(caseId: self::CASE_ID, fields: ['source' => 'microsoft365', 'fileName' => 'kapot.msg', 'reason' => 'unreadable', 'custodian' => 'B']);
		foreach (range(1, 6) as $i) {
			$this->register->seed('wooDocumentAssessment', 'a-' . $i, ['caseRef' => self::CASE_ID, 'documentRef' => 'doc-' . $i]);
		}

		$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-9', reason: 'out-of-period', note: 'Van 2019', userId: 'pjansen');

		$report = $this->collection->report(caseId: self::CASE_ID);
		self::assertSame(12, $report['arrived']);
		self::assertSame(4, $report['excluded']);
		self::assertSame(6, $report['assessed']);
		self::assertSame(2, $report['outstanding']);
		self::assertSame($report['arrived'], ($report['assessed'] + $report['excluded'] + $report['outstanding']));
		self::assertCount(4, $report['exclusions']);

		$real = new RealSchemaValidator();
		foreach ($this->register->all('wooExclusion') as $exclusion) {
			self::assertSame([], $real->errors(slug: 'wooExclusion', payload: $exclusion));
		}
	}//end testArrivedReconcilesWithReviewedAndExcluded()

	/**
	 * REQ-CRA-011: exclusions are private. The totals hold for the case whoever asks; the rows
	 * and the split per custodian are what the caller may read.
	 *
	 * @return void
	 */
	public function testExclusionsTheCallerCannotReadStillCountAndAreNotShown(): void {
		foreach (range(1, 3) as $i) {
			$this->document(id: 'doc-' . $i, custodian: 'A');
		}

		$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-3', reason: 'out-of-period', note: 'Van 2019', userId: 'pjansen');
		$this->collection->record(caseId: self::CASE_ID, fields: ['source' => 'files', 'fileName' => 'copy.pdf', 'reason' => 'duplicate', 'duplicateOf' => 'doc-1', 'custodian' => 'A']);
		$this->register->hiddenFromCaller = ['wooExclusion'];

		$report = $this->collection->report(caseId: self::CASE_ID);

		self::assertSame([], $report['exclusions'], 'no row the caller may not read is answered');
		self::assertSame(0, $this->by(rows: $report['custodians'], key: 'custodian')['A']['excluded'], 'nor is it split per custodian');
		self::assertSame(4, $report['arrived']);
		self::assertSame(2, $report['excluded'], 'the totals are the case\'s, whoever asks');
		self::assertSame(2, $report['outstanding']);
	}//end testExclusionsTheCallerCannotReadStillCountAndAreNotShown()

	public function testADocumentExcludedOutOfTheCallersSightIsNotExcludedTwice(): void {
		$this->document(id: 'doc-1', custodian: 'A');
		$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-1', reason: 'out-of-scope', note: '', userId: 'pjansen');
		$this->register->hiddenFromCaller = ['wooExclusion'];

		try {
			$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-1', reason: 'out-of-scope', note: '', userId: 'colleague');
			self::fail('the second exclusion must be refused');
		} catch (DisclosureCorpusRefused $refused) {
			self::assertSame('document_excluded', $refused->getMessage());
		}

		self::assertCount(1, $this->register->all('wooExclusion'));
	}//end testADocumentExcludedOutOfTheCallersSightIsNotExcludedTwice()

	public function testEveryNewExclusionIsReconciled(): void {
		$this->document(id: 'doc-1', custodian: 'A');

		$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-1', reason: 'out-of-scope', note: '', userId: 'pjansen');
		$this->collection->record(caseId: self::CASE_ID, fields: ['source' => 'files', 'fileName' => 'kapot.msg', 'reason' => 'unreadable']);

		self::assertSame([['case' => self::CASE_ID, 'created' => 1], ['case' => self::CASE_ID, 'created' => 1]], $this->reconciledAfterCreate);
	}//end testEveryNewExclusionIsReconciled()

	/**
	 * An exclusion the store answers as an entity is read out of it, not cast to an empty list.
	 *
	 * @return void
	 */
	public function testAnExclusionSavedAsAnEntityIsReadOutOfIt(): void {
		$register = $this->register;
		$store = new class($register) {
			public function __construct(private readonly InMemoryRegister $inner) {
			}

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$row = $this->inner->saveObject($object, $options, $_rbac, $_multitenancy);
				return new class($row) {
					public function __construct(private readonly array $row) {
					}

					public function jsonSerialize(): array {
						return $this->row;
					}
				};
			}

			public function __call(string $name, array $arguments): mixed {
				return $this->inner->$name(...$arguments);
			}
		};

		$saved = $this->collectionOver(store: $store)->record(caseId: self::CASE_ID, fields: ['source' => 'files', 'fileName' => 'kapot.msg', 'reason' => 'unreadable']);

		self::assertSame('kapot.msg', $saved['fileName']);
		self::assertSame(self::CASE_ID, $saved['case']);
		self::assertNotSame('', (string)($saved['id'] ?? ''));
	}//end testAnExclusionSavedAsAnEntityIsReadOutOfIt()

	public function testExcludingRefusesAnAssessedAnUnknownOrARepeatedDocument(): void {
		$this->document(id: 'doc-1', custodian: 'A');
		$this->document(id: 'doc-2', custodian: 'A');
		$this->register->seed('wooDocumentAssessment', 'a-1', ['caseRef' => self::CASE_ID, 'documentRef' => 'doc-1']);

		$refusals = [];
		foreach ([['doc-1', 'out-of-scope'], ['doc-x', 'out-of-scope'], ['doc-2', 'because']] as [$doc, $reason]) {
			try {
				$this->collection->exclude(caseId: self::CASE_ID, documentRef: $doc, reason: $reason, note: '', userId: 'pjansen');
			} catch (DisclosureCorpusRefused $refused) {
				$refusals[] = [$refused->getMessage(), $refused->getStatus()];
			}
		}

		$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-2', reason: 'out-of-scope', note: '', userId: 'pjansen');
		try {
			$this->collection->exclude(caseId: self::CASE_ID, documentRef: 'doc-2', reason: 'out-of-scope', note: '', userId: 'pjansen');
		} catch (DisclosureCorpusRefused $refused) {
			$refusals[] = [$refused->getMessage(), $refused->getStatus()];
		}

		self::assertSame([['document_assessed', 409], ['document_not_on_case', 404], ['unknown_reason', 400], ['document_excluded', 409]], $refusals);
		self::assertSame('A', $this->register->all('wooExclusion')[0]['custodian']);
	}//end testExcludingRefusesAnAssessedAnUnknownOrARepeatedDocument()

	public function testADuplicateIsTheCaseDocumentWithTheSameHash(): void {
		$this->document(id: 'doc-1', custodian: 'A');
		$this->document(id: 'doc-2', custodian: 'B');
		$this->register->seed('informatieobject', 'doc-1', ['integrity' => ['algorithm' => 'sha_256', 'value' => 'aaa']]);
		$this->register->seed('informatieobject', 'doc-2', ['integrity' => ['algorithm' => 'sha_256', 'value' => 'bbb']]);

		self::assertSame('doc-2', $this->collection->duplicateOf(caseId: self::CASE_ID, sha256: 'bbb'));
		self::assertSame('', $this->collection->duplicateOf(caseId: self::CASE_ID, sha256: 'ccc'));
		self::assertSame('', $this->collection->duplicateOf(caseId: 'another-case', sha256: 'aaa'), 'only this case\'s documents count');
	}//end testADuplicateIsTheCaseDocumentWithTheSameHash()

	public function testARecordedExclusionDropsEmptyFieldsAndIsStampedWithTheCase(): void {
		$saved = $this->collection->record(
			caseId: self::CASE_ID,
			fields: ['source' => 'files', 'fileName' => 'kapot.msg', 'reason' => 'unreadable', 'note' => '', 'custodian' => null]
		);

		self::assertSame(self::CASE_ID, $saved['case']);
		self::assertSame('kapot.msg', $saved['fileName']);
		self::assertArrayNotHasKey('note', $saved);
		self::assertArrayNotHasKey('custodian', $saved);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $saved['excludedAt']);
	}//end testARecordedExclusionDropsEmptyFieldsAndIsStampedWithTheCase()
}//end class
