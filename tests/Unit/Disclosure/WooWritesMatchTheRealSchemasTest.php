<?php

/**
 * Every Woo write fits the schema dossiq ships, value by value.
 *
 * The e2e Woo journey (portaliq#1001) hit two 500s the unit tests could not
 * see: the Woo decision was written with the decision type's NAME where the
 * decision schema declares the uuid of a decisionType, and the seeded Woo case
 * type never imported because its references were slugs where uuids are
 * declared. Both were keys the schema declares with values it refuses. This
 * validates the exact payloads (and the seed rows) against the merged register
 * with the validator OpenRegister is built on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Disclosure
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-decision-schema-declares-the-woo-fields-its-writers-send-req-wpi-006
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Disclosure;

use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\DecisionDocument\AssessedDecision;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\Publication\PublicationSources;
use OCA\Dossiq\Service\Publication\OpenCatalogiApiClient;
use OCA\Dossiq\Service\Publication\PublicationCategory;
use OCA\Dossiq\Service\Publication\OutcomePublisher;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCA\Dossiq\Tests\Support\UuidAnsweringRegister;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Service\Publication\CasePublicationState;
use OCA\Dossiq\Service\Intake\RequestCaseIntake;
use OCP\App\IAppManager;
use OCP\Files\IRootFolder;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Seed rows, decision, assessment, request and publication against the real schemas.
 */
#[UsesClass(\OCA\Dossiq\Service\AssessmentBatchTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\PartlyPublicRows::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\CaseDecisionLink::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRequesterProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\WrittenCase::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\CasePublicationState::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRequestForm::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\RegisterFragmentMerger::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublicationCategory::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublicationResultLink::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CollectionCaseLinks::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\SystemCaseStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\UnscopedObjectReader::class)]
#[UsesClass(\OCA\Dossiq\Review\OutstandingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Review\DisclosureAssessmentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionRecordComposer::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PublicationReadiness::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublicationSources::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\CatalogTransport::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\PublishPreconditions::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\DecisionPublicationRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeHandling::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseOpeningDefaults::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReadableDay::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\AccessExceptionValue::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\IntakeRegister::class)]
#[UsesClass(\OCA\Dossiq\Review\CaseDocumentScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentBatchWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CaseTypeProperties::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\CollectionLink::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosurePublicationSummary::class)]
#[UsesClass(\OCA\Dossiq\Service\AssembledDecision::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionRaiser::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\LocalDecisionRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\DisclosureDecisionSubject::class)]
#[UsesClass(\OCA\Dossiq\Service\Publication\DisclosableDocumentCheck::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\AssessedDecisionReadiness::class)]
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\AssessedDecision::class)]
#[CoversClass(\OCA\Dossiq\Review\DocumentAssessments::class)]
#[CoversClass(\OCA\Dossiq\Service\Intake\RequestCaseIntake::class)]
#[CoversClass(\OCA\Dossiq\Service\Publication\OutcomePublisher::class)]
class WooWritesMatchTheRealSchemasTest extends TestCase {

	private const CASE = '3c0f5a00-0000-4000-a000-0000000c0001';

	/**
	 * The merged register and its validator.
	 *
	 * @var RealSchemaValidator
	 */
	private RealSchemaValidator $real;

	/**
	 * The rows.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Settings answering from the real register.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Load the register and configure the way the import does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->real = new RealSchemaValidator();
		$config = ['register' => 'dossiq'];
		foreach (SchemaSlugMap::SLUG_TO_CONFIG_KEY as $slug => $key) {
			if (isset($this->real->schemas[$slug]) === true) {
				$config[$key] = $slug;
			}
		}

		$this->store = new InMemoryRegister();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn(new UuidAnsweringRegister(store: $this->store));
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$settings->method('getWooPublicationConfigValue')->willReturnCallback(
			fn (string $key): string => (SettingsService::WOO_PUBLICATION_DEFAULTS[$key] ?? '')
		);
		$this->settings = $settings;
	}//end setUp()

	/**
	 * Assert a row fits its schema.
	 *
	 * @param string               $slug     The schema.
	 * @param array<string, mixed> $row      The row.
	 * @param bool                 $creating Whether `required` applies.
	 *
	 * @return void
	 */
	private function assertFits(string $slug, array $row, bool $creating = true): void {
		self::assertSame([], $this->real->errors(slug: $slug, payload: $row, creating: $creating), json_encode($row));
	}//end assertFits()

	/**
	 * Every Woo seed row imports: its references are uuids where uuids are declared.
	 *
	 * @return void
	 */
	public function testEveryWooSeedRowFitsItsSchema(): void {
		$checked = 0;
		foreach ($this->real->objects as $object) {
			$slug = (string)($object['@self']['slug'] ?? '');
			if (str_starts_with($slug, 'woo-verzoek') === false) {
				continue;
			}

			$this->assertFits(slug: (string)$object['@self']['schema'], row: $object);
			$checked++;
		}

		// 23 since one-term-engine dropped `verdagingReden`: the reason for an
		// extension is the term's `verleng` rationale, not a case property.
		self::assertGreaterThanOrEqual(23, $checked, 'the type, its statuses, results, properties and decision type');
	}//end testEveryWooSeedRowFitsItsSchema()

	/**
	 * The Woo decision names its decision type by the uuid the Woo case type declares.
	 *
	 * @return void
	 */
	public function testTheAssembledDecisionFitsTheDecisionSchema(): void {
		$assessments = $this->createMock(originalClassName: DocumentAssessments::class);
		$assessments->method('getOutstanding')->willReturn(['count' => 0, 'documents' => []]);
		$assessments->method('getDocumentsUnderReview')->willReturn([['id' => 'io-1']]);
		$this->store->seed(schema: 'case', uuid: self::CASE, row: ['title' => 'Parkeren', 'caseType' => RequestCaseIntake::CASE_TYPE_ID]);
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-1', row: ['caseRef' => self::CASE, 'documentRef' => 'io-1', 'classification' => 'openbaar']);

		$delegation = $this->createMock(ContractDecisionDelegationService::class);
		$delegation->method('raiseDecision')->willReturn('decidiq-decision-1');
		$service = new AssessedDecision(
			settingsService: $this->settings,
			assessmentService: $assessments,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			decisionDelegation: $delegation
		);
		$result = $service->assembleDecision(caseId: self::CASE);

		$decision = $this->store->row(schema: 'decision', uuid: $result['decisionId']);
		$this->assertFits(slug: 'decision', row: $decision);
		self::assertSame(expected: AssessedDecision::DECISION_TYPE_ID, actual: $decision['decisionType']);

		$wooType = array_values(array_filter($this->real->objects, fn (array $o): bool => ($o['@self']['slug'] ?? '') === 'woo-verzoek'))[0];
		self::assertContains(needle: AssessedDecision::DECISION_TYPE_ID, haystack: $wooType['decisionTypes']);
		$this->assertFits(slug: 'case', row: $this->store->row(schema: 'case', uuid: self::CASE), creating: false);
	}//end testTheAssembledDecisionFitsTheDecisionSchema()

	/**
	 * An assessment row fits the assessment schema, dates with their offset.
	 *
	 * @return void
	 */
	public function testAnAssessmentRowFitsItsSchema(): void {
		foreach ($this->real->objects as $index => $object) {
			if (($object['@self']['schema'] ?? '') === 'wooRefusalGround') {
				$this->store->seed(schema: 'wooRefusalGround', uuid: 'ground-' . $index, row: $object);
			}
		}

		$service = new DocumentAssessments(
			settingsService: $this->settings,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$service->bulkUpsert(caseId: self::CASE, assessments: [['documentRef' => 'io-1', 'classification' => 'deels_openbaar', 'weigeringsgronden' => ['5.1.2.e']]]);

		$rows = $this->store->all(schema: 'wooDocumentAssessment');
		self::assertCount(1, $rows);
		$this->assertFits(slug: 'wooDocumentAssessment', row: $rows[0]);
	}//end testAnAssessmentRowFitsItsSchema()

	/**
	 * A request without a period, and its case objects, fit the case and caseObject schemas.
	 *
	 * @return void
	 */
	public function testARequestCaseFitsTheCaseSchema(): void {
		$this->store->seed(schema: 'caseType', uuid: RequestCaseIntake::CASE_TYPE_ID, row: ['title' => 'Woo-verzoek', 'initialStatus' => '3c0f5a00-0000-4000-a000-00000000b001']);
		$this->store->seed(schema: 'collection', uuid: 'col-1', row: [
			'title' => 'Parkeren', 'owner' => 'sub-1', 'sourceOf' => [],
			'items' => [['id' => 'i1', 'publication' => 'pub-1', 'attachment' => null, 'note' => '', 'addedAt' => '2026-09-01T10:00:00+00:00', 'addedBy' => 'resident']],
		]);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(fn (string $path): string => 'https://gemeente.test' . $path);

		$intake = new RequestCaseIntake(settingsService: $this->settings, urlGenerator: $urls, logger: $this->createMock(LoggerInterface::class));
		$result = $intake->start(['subjectRef' => 'sub-1', 'collectionId' => 'col-1', 'onderwerp' => 'Parkeren', 'omschrijving' => '', 'origin' => 'portal']);

		$this->assertFits(slug: 'case', row: $this->store->row(schema: 'case', uuid: $result['caseId']));
		foreach ($this->store->all(schema: 'caseObject') as $object) {
			// The in-memory store's ids are not uuids; OpenRegister's are.
			$object['case'] = self::CASE;
			$this->assertFits(slug: 'caseObject', row: $object);
		}
	}//end testARequestCaseFitsTheCaseSchema()

	/**
	 * Publishing writes a decision and a case state that fit their schemas.
	 *
	 * @return void
	 */
	public function testPublishingWritesFitTheirSchemas(): void {
		$this->store->seed(schema: 'case', uuid: self::CASE, row: ['title' => 'Parkeren', 'caseType' => RequestCaseIntake::CASE_TYPE_ID, 'wooPublicationStatus' => 'ready']);
		$this->store->seed(
			schema: 'decision',
			uuid: 'dec-1',
			row: ['title' => 'Besluit Parkeren', 'case' => self::CASE, 'decisionType' => AssessedDecision::DECISION_TYPE_ID, 'wooSummary' => ['openbaar' => 1]]
		);
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-1', row: ['caseRef' => self::CASE, 'documentRef' => 'io-1', 'classification' => 'openbaar']);
		$this->store->seed(schema: 'zaakinformatieobject', uuid: 'zio-1', row: ['case' => self::CASE, 'informatieobject' => 'io-1']);
		$this->store->seed(schema: 'informatieobject', uuid: 'io-1', row: ['title' => 'Nota', 'fileName' => 'nota.pdf', 'format' => 'application/pdf', 'content' => base64_encode('pdf')]);

		$client = $this->createMock(OpenCatalogiApiClient::class);
		$client->method('createPublication')->willReturn(['id' => 'pub-1']);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$apps->method('isEnabledForUser')->willReturn(true);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(fn (string $path): string => 'https://gemeente.test' . $path);

		$service = new OutcomePublisher(
			settingsService: $this->settings,
			apiClient: $client,
			publicationCategory: new PublicationCategory(),
			appManager: $apps,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			dossierReturn: null,
			caseLedger: new CasePublicationState(
				settingsService: $this->settings,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				urlGenerator: $urls
			),
			sources: new PublicationSources(
				settingsService: $this->settings,
				caseDocuments: new DisclosureCaseDocuments(
					settingsService: $this->settings,
					rootFolder: $this->createMock(originalClassName: IRootFolder::class),
					logger: $this->createMock(originalClassName: LoggerInterface::class)
				),
			),
		);

		$published = $service->publish(self::CASE);
		self::assertTrue($published['available'], (string)($published['reason'] ?? ''));
		$this->assertFits(slug: 'decision', row: $this->store->row(schema: 'decision', uuid: 'dec-1'));
		$this->assertFits(slug: 'case', row: $this->store->row(schema: 'case', uuid: self::CASE), creating: false);

		self::assertTrue($service->withdraw('', self::CASE)['available']);
		$this->assertFits(slug: 'decision', row: $this->store->row(schema: 'decision', uuid: 'dec-1'));
	}//end testPublishingWritesFitTheirSchemas()
}//end class
