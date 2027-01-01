<?php

/**
 * Case Document Drafts Test
 *
 * A document drafted from the template a case type names, asked of filinq
 * through its real DocumentGenerationRequestedEvent (the declaration-only stub
 * the analysers also read) and filed on the case. The Woo case type's real
 * `documentDrafts.decision` declaration is run over a case with one
 * assessment of each classification.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Drafts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-document-drafts/spec.md#requirement-the-draft-is-asked-of-filinq-and-filed-on-the-case-req-cdd-003
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Drafts;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\Drafts\CaseDocumentDrafts;
use OCA\Dossiq\Service\Drafts\CaseDraftData;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\GeneratedDocumentFiler;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Drafts\CaseDocumentDrafts::class)]
#[UsesClass(\OCA\Dossiq\Service\Drafts\CaseDraftData::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseRecordLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CaseDocumentDraftsTest extends TestCase {

	private const CASE_ID = '66666666-6666-4666-8666-666666666666';

	private const CASE_TYPE = '77777777-7777-4777-8777-777777777777';

	private InMemoryRegister $register;

	/** @var array<string, mixed> */
	private array $caseType = [];

	private ?DocumentGenerationRequestedEvent $request = null;

	private string $filinq = 'ok';

	private bool $filerThrows = false;

	/** @var list<array<string, mixed>> */
	private array $filed = [];

	private CaseDocumentDrafts $drafts;

	protected function setUp(): void {
		$this->register = new InMemoryRegister();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'case_schema' => 'case',
				'woo_assessment_schema' => 'wooDocumentAssessment',
			][$key] ?? $default
		);
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturnCallback(fn (string $id): array => $id === self::CASE_TYPE ? $this->caseType : []);

		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				self::assertInstanceOf(DocumentGenerationRequestedEvent::class, $event);
				$this->request = $event;
				if ($this->filinq === 'ok') {
					$event->setResult(['fileId' => 91, 'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'name' => 'Besluit.docx']);
				}

				if ($this->filinq === 'nofile') {
					$event->setResult(['name' => 'Besluit.docx']);
				}

				if ($this->filinq === 'error') {
					$event->setError('template not found: woo-besluit');
				}
			}
		);

		$filer = $this->createMock(GeneratedDocumentFiler::class);
		$filer->method('file')->willReturnCallback(
			function (string $caseId, int $fileId, string $title, string $mime, array $metadata): array {
				if ($this->filerThrows === true) {
					throw new \RuntimeException('the case folder is locked');
				}

				$this->filed[] = ['caseId' => $caseId, 'fileId' => $fileId, 'title' => $title, 'metadata' => $metadata];
				return ['id' => 'io-1'];
			}
		);

		$this->drafts = new CaseDocumentDrafts(
			settingsService: $settings,
			caseTypes: new CaseTypeStore(settingsService: $settings),
			resolver: $resolver,
			draftData: new CaseDraftData(),
			events: $events,
			filer: $filer,
		);

		$this->register->seed('case', self::CASE_ID, ['caseType' => self::CASE_TYPE, 'identifier' => 'WOO-2026-0007', 'title' => 'Stationsweg', 'startDate' => '2026-09-01']);
		$this->register->seed('wooDocumentAssessment', 'a-2', ['caseRef' => self::CASE_ID, 'documentRef' => 'doc-b', 'classification' => 'deels_openbaar', 'weigeringsgronden' => ['5.1.2e']]);
		$this->register->seed('wooDocumentAssessment', 'a-1', ['caseRef' => self::CASE_ID, 'documentRef' => 'doc-a', 'classification' => 'openbaar']);
		$this->register->seed('wooDocumentAssessment', 'a-3', ['caseRef' => self::CASE_ID, 'documentRef' => 'doc-c', 'classification' => 'niet_openbaar', 'weigeringsgronden' => ['5.1.1c']]);
		$this->register->seed('wooDocumentAssessment', 'a-x', ['caseRef' => 'another-case', 'documentRef' => 'doc-x', 'classification' => 'openbaar']);
	}//end setUp()

	/**
	 * The Woo case type's real declaration, read from the shipped fragment.
	 *
	 * @return void
	 */
	private function wooCaseType(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/register.d/81-woo-verzoek.json'), true);
		foreach ($fragment['components']['objects'] as $object) {
			if (($object['@self']['slug'] ?? '') === 'woo-verzoek') {
				$this->caseType = $object;
			}
		}
	}//end wooCaseType()

	public function testTheWooDecisionIsDraftedFromItsCaseTypesTemplateAndFiled(): void {
		$this->wooCaseType();

		$answer = $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision');

		self::assertSame(['status' => 'drafted', 'reason' => '', 'informatieobject' => 'io-1', 'fileId' => 91], $answer);
		$request = $this->request?->getRequest() ?? [];
		self::assertSame('woo-besluit', $request['templateSlug']);
		self::assertSame('dossiq', $request['templateNamespace']);
		self::assertSame(['register' => 'dossiq', 'schema' => 'case', 'id' => self::CASE_ID], $request['object']);
		self::assertSame('dossiq', $this->request?->getRequestingApp());

		$decision = $request['data']['wooDecision'];
		self::assertSame('WOO-2026-0007', $decision['reference']);
		self::assertSame('partially-disclose', $decision['decisionKind']);
		self::assertSame('Stationsweg', $decision['subject']);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $decision['decisionDate']);
		self::assertSame(
			[
				['documentRef' => 'doc-a', 'assessment' => 'disclose', 'groundCodes' => [], 'inventoryNumber' => 1],
				['documentRef' => 'doc-b', 'assessment' => 'partially-disclose', 'groundCodes' => ['5.1.2e'], 'inventoryNumber' => 2],
				['documentRef' => 'doc-c', 'assessment' => 'withhold', 'groundCodes' => ['5.1.1c'], 'inventoryNumber' => 3],
			],
			$decision['documents'],
			'every assessment of this case and no other, numbered in a stable order'
		);
		self::assertSame(self::CASE_ID, $this->filed[0]['caseId']);
		self::assertSame('draft', $this->filed[0]['metadata']['status']);
	}//end testTheWooDecisionIsDraftedFromItsCaseTypesTemplateAndFiled()

	/**
	 * The decision data carries exactly the keys filinq checks, with the day the request came in.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#scenario-the-woodecision-has-the-shape-filinq-checks
	 *
	 * @return void
	 */
	public function testTheWooDecisionCarriesTheShapeFilinqChecks(): void {
		$this->wooCaseType();

		$this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision');

		$decision = ($this->request?->getRequest() ?? [])['data']['wooDecision'];
		foreach (['reference', 'subject', 'receivedAt', 'decisionDate', 'decisionKind', 'documents'] as $key) {
			self::assertArrayHasKey($key, $decision, 'the decision lacks ' . $key);
		}

		self::assertSame('2026-09-01', $decision['receivedAt']);
		$documents = $decision['documents'];
		self::assertCount(3, $documents);
		self::assertCount(3, array_unique(array_column($documents, 'inventoryNumber')), 'inventory numbers are unique');
		self::assertSame(['disclose', 'partially-disclose', 'withhold'], array_column($documents, 'assessment'));
		self::assertSame([], $documents[0]['groundCodes']);
		self::assertNotSame([], $documents[1]['groundCodes']);
		self::assertNotSame([], $documents[2]['groundCodes']);
	}//end testTheWooDecisionCarriesTheShapeFilinqChecks()

	public function testFilinqsErrorIsTheReasonAndNothingIsFiled(): void {
		$this->wooCaseType();
		$this->filinq = 'error';

		$answer = $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision');

		self::assertSame('failed', $answer['status']);
		self::assertSame('template not found: woo-besluit', $answer['reason']);
		self::assertSame([], $this->filed);
	}//end testFilinqsErrorIsTheReasonAndNothingIsFiled()

	public function testAnUnhandledEventIsFilinqMissing(): void {
		$this->wooCaseType();
		$this->filinq = 'absent';

		self::assertSame('filinq-missing', $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision')['status']);
		self::assertSame([], $this->filed);
	}//end testAnUnhandledEventIsFilinqMissing()

	public function testTheInventoryIsDraftedFromItsOwnTemplate(): void {
		$this->wooCaseType();

		self::assertSame('drafted', $this->drafts->draft(caseId: self::CASE_ID, purpose: 'inventory')['status']);
		self::assertSame('woo-inventarislijst', ($this->request?->getRequest() ?? [])['templateSlug']);
		self::assertSame(expected: self::CASE_ID, actual: $this->filed[0]['caseId'], message: 'the inventory is filed on the case');
	}//end testTheInventoryIsDraftedFromItsOwnTemplate()

	/**
	 * The inventory and the decision both carry the refusal grounds of a partly disclosed document.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#scenario-weigeringsgrond-for-partially-disclosed-documents
	 *
	 * @return void
	 */
	public function testThePartlyDisclosedDocumentsGroundsAreInTheInventoryAndTheDecision(): void {
		$this->wooCaseType();

		foreach (['inventory', 'decision'] as $purpose) {
			$this->drafts->draft(caseId: self::CASE_ID, purpose: $purpose);
			$documents = ($this->request?->getRequest() ?? [])['data']['wooDecision']['documents'];
			$partly = array_values(array_filter($documents, static fn (array $row): bool => $row['assessment'] === 'partially-disclose'));

			self::assertCount(1, $partly, $purpose . ' lists the partly disclosed document');
			self::assertSame(['5.1.2e'], $partly[0]['groundCodes'], $purpose . ' names its weigeringsgrond');
		}
	}//end testThePartlyDisclosedDocumentsGroundsAreInTheInventoryAndTheDecision()

	/**
	 * The Woo case type drafts its decision and its inventory; a case type that drafts nothing has none.
	 *
	 * @return void
	 */
	public function testTheDraftedDocumentTypesAreEveryPurposesType(): void {
		$this->wooCaseType();
		$types = $this->drafts->documentTypesForCase(caseId: self::CASE_ID);
		self::assertContains(needle: 'Besluit', haystack: $types);

		$this->caseType = [];
		self::assertSame(expected: [], actual: $this->drafts->documentTypesForCase(caseId: self::CASE_ID));
	}//end testTheDraftedDocumentTypesAreEveryPurposesType()

	public function testAnUndeclaredPurposeAsksNothing(): void {
		$this->wooCaseType();

		self::assertSame('not-declared', $this->drafts->draft(caseId: self::CASE_ID, purpose: 'nonsense')['status']);
		self::assertNull($this->request);
	}//end testAnUndeclaredPurposeAsksNothing()

	public function testDataThatCannotBeBuiltIsRefusedBeforeFilinqIsAsked(): void {
		$this->caseType = ['documentDrafts' => ['letter' => ['templateSlug' => 'letter', 'fields' => [['to' => 'reference', 'from' => 'missing', 'required' => true]]]]];

		$answer = $this->drafts->draft(caseId: self::CASE_ID, purpose: 'letter');

		self::assertSame(['status' => 'refused', 'reason' => 'draft-field-empty:reference', 'informatieobject' => '', 'fileId' => 0], $answer);
		self::assertNull($this->request);
	}//end testDataThatCannotBeBuiltIsRefusedBeforeFilinqIsAsked()

	public function testWithoutADataKeyTheDataSitsBesideTheCase(): void {
		$this->caseType = ['documentDrafts' => ['letter' => ['templateSlug' => 'letter', 'templateNamespace' => 'shared', 'fields' => [['to' => 'reference', 'from' => 'identifier']]]]];

		$this->drafts->draft(caseId: self::CASE_ID, purpose: 'letter');

		$request = $this->request?->getRequest() ?? [];
		self::assertSame('WOO-2026-0007', $request['data']['reference']);
		self::assertSame('Stationsweg', $request['data']['case']['title']);
		self::assertSame('shared', $request['templateNamespace']);
		self::assertSame('pdf', $request['format']);
	}//end testWithoutADataKeyTheDataSitsBesideTheCase()

	/**
	 * A result that names no stored file is a failure, and nothing is filed.
	 *
	 * @return void
	 */
	public function testAResultWithoutAStoredFileIsFailedAndNothingIsFiled(): void {
		$this->wooCaseType();
		$this->filinq = 'nofile';

		$answer = $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision');

		self::assertSame(['status' => 'failed', 'reason' => 'filinq-stored-no-file', 'informatieobject' => '', 'fileId' => 0], $answer);
		self::assertSame([], $this->filed);
	}//end testAResultWithoutAStoredFileIsFailedAndNothingIsFiled()

	/**
	 * A filing that throws is a failure that still names the stored file.
	 *
	 * @return void
	 */
	public function testAFilingThatThrowsIsFailedAndKeepsTheFileId(): void {
		$this->wooCaseType();
		$this->filerThrows = true;

		$answer = $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision');

		self::assertSame(
			['status' => 'failed', 'reason' => 'not-filed: the case folder is locked', 'informatieobject' => '', 'fileId' => 91],
			$answer
		);
	}//end testAFilingThatThrowsIsFailedAndKeepsTheFileId()

	/**
	 * The declaration for a case is its case type's declaration for the
	 * purpose; a case without a case type, a blank purpose or a declaration
	 * without a template has none.
	 *
	 * @return void
	 */
	public function testTheDeclarationForACaseIsItsCaseTypesDeclaration(): void {
		$letter = ['templateSlug' => 'letter', 'fields' => []];
		$this->caseType = ['documentDrafts' => ['letter' => $letter, 'blank' => ['templateSlug' => '  ']]];
		$this->register->seed('case', 'case-without-type', ['identifier' => 'X-1']);

		self::assertSame($letter, $this->drafts->declarationForCase(caseId: self::CASE_ID, purpose: 'letter'));
		self::assertSame([], $this->drafts->declarationForCase(caseId: self::CASE_ID, purpose: ''));
		self::assertSame([], $this->drafts->declarationForCase(caseId: self::CASE_ID, purpose: 'blank'));
		self::assertSame([], $this->drafts->declarationForCase(caseId: 'case-without-type', purpose: 'letter'));
	}//end testTheDeclarationForACaseIsItsCaseTypesDeclaration()

	/**
	 * Only well-formed declarations name document types, and a case without
	 * a case type has none.
	 *
	 * @return void
	 */
	public function testOnlyWellFormedDeclarationsNameDocumentTypes(): void {
		$this->caseType = ['documentDrafts' => ['broken' => 'not-a-declaration', 'unnamed' => ['templateSlug' => 'x'], 'letter' => ['templateSlug' => 'letter', 'documentType' => ' Brief ']]];
		$this->register->seed('case', 'case-without-type', ['identifier' => 'X-1']);

		self::assertContains(needle: 'Brief', haystack: $this->drafts->documentTypesForCase(caseId: self::CASE_ID));
		self::assertNotContains(needle: '', haystack: $this->drafts->documentTypesForCase(caseId: self::CASE_ID));
		self::assertSame(expected: [], actual: $this->drafts->documentTypesForCase(caseId: 'case-without-type'));
	}//end testOnlyWellFormedDeclarationsNameDocumentTypes()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without filinq's request event the draft is filinq-missing and nothing is asked or filed.
	 *
	 * @return void
	 */
	public function testNoFilinqEventClassIsFilinqMissing(): void {
		$this->wooCaseType();
		FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === CaseDocumentDrafts::REQUEST_EVENT ? false : \class_exists($class, $autoload)));

		self::assertSame(['status' => 'filinq-missing', 'reason' => 'filinq-not-installed', 'informatieobject' => '', 'fileId' => 0], $this->drafts->draft(caseId: self::CASE_ID, purpose: 'decision'));
		self::assertNull($this->request);
		self::assertSame([], $this->filed);
	}//end testNoFilinqEventClassIsFilinqMissing()

	/**
	 * A related schema the app has no setting for contributes no rows.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRelatedSchemaReadsNoRows(): void {
		$this->wooCaseType();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->register);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default
		);
		$resolver = $this->createMock(CaseTypeResolver::class);
		$resolver->method('effectiveCaseType')->willReturn($this->caseType);
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->request = $event;
				$event->setResult(['fileId' => 92, 'mime' => 'application/pdf', 'name' => 'Besluit.pdf']);
			}
		);
		$filer = $this->createMock(GeneratedDocumentFiler::class);
		$filer->method('file')->willReturn(['id' => 'io-2']);
		$drafts = new CaseDocumentDrafts(
			settingsService: $settings,
			caseTypes: new CaseTypeStore(settingsService: $settings),
			resolver: $resolver,
			draftData: new CaseDraftData(),
			events: $events,
			filer: $filer,
		);

		self::assertSame('drafted', $drafts->draft(caseId: self::CASE_ID, purpose: 'decision')['status']);
		self::assertSame([], ($this->request?->getRequest() ?? [])['data']['wooDecision']['documents']);
	}//end testAnUnconfiguredRelatedSchemaReadsNoRows()
}//end class
