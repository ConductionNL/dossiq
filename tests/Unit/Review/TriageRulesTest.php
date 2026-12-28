<?php

/**
 * Tests for TriageRules: visible rules that mark unmarked documents without opening them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Review;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\DocumentText;
use OCA\Dossiq\Review\TriageConditions;
use OCA\Dossiq\Review\TriageFacts;
use OCA\Dossiq\Review\TriageRules;
use OCA\Dossiq\Service\Access\CaseReviewerAccess;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 *
 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
 */
#[UsesClass(\OCA\Dossiq\Review\TriageConditions::class)]
#[UsesClass(\OCA\Dossiq\Review\TriageFacts::class)]
#[UsesClass(\OCA\Dossiq\Review\RuleMarkings::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[CoversClass(\OCA\Dossiq\Review\TriageRules::class)]
class TriageRulesTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * The extracted text by file id.
	 *
	 * @var array<int, string>
	 */
	private array $texts = [];

	/**
	 * The text double.
	 *
	 * @var DocumentText&MockObject
	 */
	private DocumentText $text;

	/**
	 * The reviewer access double.
	 *
	 * @var CaseReviewerAccess&MockObject
	 */
	private CaseReviewerAccess $access;

	/**
	 * An empty register; documents are added per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->access = $this->createMock(CaseReviewerAccess::class);
		// Every record of the case regardless of the caller, as CaseRecordLookup reads it.
		$this->access->method('recordsOf')->willReturnCallback(
			fn (string $schemaKey, string $caseField, string $caseId): array => array_values(
				array_filter($this->store->all(schema: 'triageRule'), static fn (array $row): bool => ($row[$caseField] ?? '') === $caseId)
			)
		);
		$this->text = $this->createMock(DocumentText::class);
		$this->text->method('extracted')->willReturnCallback(fn (array $document): ?string => ($this->texts[(int)($document['fileId'] ?? 0)] ?? null));
	}//end setUp()

	/**
	 * Add a document to case X with its provenance and, optionally, its review.
	 *
	 * @param string               $id         The document uuid.
	 * @param array<string, mixed> $provenance The provenance on its record.
	 * @param array<string, mixed> $record     More fields of its record.
	 * @param array<string, mixed>|null $review Its review, or null for none.
	 *
	 * @return void
	 */
	private function document(string $id, array $provenance = [], array $record = [], ?array $review = null): void {
		$this->store->seed(schema: 'informatieobject', uuid: $id, row: ($record + ['title' => $id, 'provenance' => $provenance]));
		$this->store->seed(schema: 'zaakinformatieobject', uuid: 'join-'.$id, row: ['case' => 'case-x', 'informatieobject' => $id]);
		if ($review !== null) {
			$this->store->seed(schema: 'documentReview', uuid: 'review-'.$id, row: ($review + ['case' => 'case-x', 'documentRef' => $id]));
		}
	}//end document()

	/**
	 * A mail from an address, with no review.
	 *
	 * @param string $id   The document uuid.
	 * @param string $from The sender.
	 *
	 * @return void
	 */
	private function mail(string $id, string $from): void {
		$this->document(id: $id, provenance: ['source' => 'files', 'mail' => ['from' => $from, 'to' => ['b@gemeente.nl']]], record: ['format' => 'message/rfc822']);
	}//end mail()

	/**
	 * The rules service over the store.
	 *
	 * @param array<string, string> $overrides Config values that replace the defaults.
	 *
	 * @return TriageRules
	 */
	private function rules(array $overrides = []): TriageRules {
		$config = $overrides + ['register' => 'dossiq', 'document_review_schema' => 'documentReview', 'triage_rule_schema' => 'triageRule', 'dossier_informatieobject_schema' => 'informatieobject', 'dossier_zaakinformatieobject_schema' => 'zaakinformatieobject'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$logger = $this->createMock(LoggerInterface::class);
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $settings,
			rootFolder: $this->createMock(originalClassName: IRootFolder::class),
			logger: $logger
		);

		return new TriageRules(
			settingsService: $settings,
			reviews: new DocumentRelevance(settingsService: $settings, logger: $logger),
			caseDocuments: $caseDocuments,
			facts: new TriageFacts(
				caseDocuments: $caseDocuments,
				provenance: new CaseDocumentProvenance(store: new DocumentRecordStore(settingsService: $settings), caseDocuments: $caseDocuments),
				text: $this->text,
				logger: $logger,
			),
			conditions: new TriageConditions(),
			reviewerAccess: $this->access,
			logger: $logger,
		);
	}//end rules()

	/**
	 * The review of a document as stored.
	 *
	 * @param string $id The document uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function reviewOf(string $id): array {
		foreach ($this->store->all('documentReview') as $review) {
			if (($review['documentRef'] ?? '') === $id) {
				return $review;
			}
		}

		return [];
	}//end reviewOf()

	/**
	 * The scenario: "Nieuwsbrieven" sets aside 5 unmarked mails from its domain, and none was opened.
	 *
	 * @return void
	 */
	public function testARuleSetsAsideNewsletters(): void {
		for ($n = 1; $n <= 5; $n++) {
			$this->mail(id: 'mail-'.$n, from: 'redactie@nieuwsbrief.example.nl');
		}

		$this->mail(id: 'mail-other', from: 'a.dewit@gemeente.nl');
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$this->text->expects($this->never())->method('extracted');

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(['Nieuwsbrieven' => 5], $applied['counts']);
		$this->assertSame(6, $applied['considered']);
		for ($n = 1; $n <= 5; $n++) {
			$review = $this->reviewOf(id: 'mail-'.$n);
			$this->assertSame('out-of-scope', $review['relevance']);
			$this->assertSame('rule', $review['relevanceSource']);
			$this->assertSame('Nieuwsbrieven', $review['rule']);
		}

		$this->assertSame([], $this->reviewOf(id: 'mail-other'), 'a document no rule matched keeps no review');
	}//end testARuleSetsAsideNewsletters()

	/**
	 * Rules run in order and the first match decides.
	 *
	 * @return void
	 */
	public function testTheFirstMatchingRuleDecides(): void {
		$this->document(id: 'doc-1', provenance: ['source' => 'files', 'custodian' => 'A. de Wit']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Tweede', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'out-of-scope', 'order' => 2]);
		$rules->save(caseId: 'case-x', input: ['name' => 'Eerste', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'in-scope', 'order' => 1]);

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(1, $applied['counts']['Eerste']);
		$this->assertSame(0, $applied['counts']['Tweede']);
		$this->assertSame('in-scope', $this->reviewOf(id: 'doc-1')['relevance']);
	}//end testTheFirstMatchingRuleDecides()

	/**
	 * Whoever applies the rules applies the case's rules, also the ones they hold no grant on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-rules-mark-documents-without-opening-them-visibly-req-wrt-002
	 */
	public function testApplyRunsRulesTheCallerCannotRead(): void {
		$this->document(id: 'doc-1', provenance: ['source' => 'files', 'custodian' => 'A. de Wit']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Persoon', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'out-of-scope']);
		$this->store->hiddenFromCaller = ['triageRule'];

		$this->assertSame([], $rules->forCase(caseId: 'case-x'), 'the listing is what the caller may read');
		$this->assertSame(1, $rules->apply(caseId: 'case-x')['counts']['Persoon']);
	}//end testApplyRunsRulesTheCallerCannotRead()

	/**
	 * A rule never changes a reviewer's marking, also not one set back to unmarked.
	 *
	 * @return void
	 */
	public function testARuleNeverChangesAReviewersMarking(): void {
		$this->document(id: 'doc-in', provenance: ['custodian' => 'A. de Wit'], review: ['relevance' => 'in-scope', 'relevanceSource' => 'reviewer']);
		$this->document(id: 'doc-back', provenance: ['custodian' => 'A. de Wit'], review: ['relevance' => 'unmarked', 'relevanceSource' => 'reviewer']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Persoon', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'out-of-scope']);

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(0, $applied['marked']);
		$this->assertSame('in-scope', $this->reviewOf(id: 'doc-in')['relevance']);
		$this->assertSame('unmarked', $this->reviewOf(id: 'doc-back')['relevance']);
	}//end testARuleNeverChangesAReviewersMarking()

	/**
	 * A reviewer's overturn records the rule, applying again leaves it, and the rule list counts it.
	 *
	 * @return void
	 */
	public function testAnOverturnRecordsTheRule(): void {
		$this->mail(id: 'mail-1', from: 'redactie@nieuwsbrief.example.nl');
		$this->mail(id: 'mail-2', from: 'redactie@nieuwsbrief.example.nl');
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$rules->apply(caseId: 'case-x');

		$config = ['register' => 'dossiq', 'document_review_schema' => 'documentReview'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		(new DocumentRelevance(settingsService: $settings, logger: $this->createMock(LoggerInterface::class)))
			->mark(caseId: 'case-x', documentRef: 'mail-1', relevance: 'in-scope', userId: 'reviewer-a');

		$again = $rules->apply(caseId: 'case-x');

		$review = $this->reviewOf(id: 'mail-1');
		$this->assertSame('in-scope', $review['relevance']);
		$this->assertSame('reviewer', $review['relevanceSource']);
		$this->assertSame('Nieuwsbrieven', $review['overturnedRule']);
		$this->assertSame(0, $again['marked']);

		$listed = $rules->forCase(caseId: 'case-x');
		$this->assertSame(1, $listed[0]['decided']);
		$this->assertSame(1, $listed[0]['overturned']);
	}//end testAnOverturnRecordsTheRule()

	/**
	 * A document without extracted text matches no text condition, the contains nor the not-contains one.
	 *
	 * @return void
	 */
	public function testADocumentWithoutTextNeverMatchesATextCondition(): void {
		$this->document(id: 'doc-text', record: ['fileId' => 11]);
		$this->document(id: 'doc-none', record: ['fileId' => 12]);
		$this->texts = [11 => 'Overleg over het fietspad langs de Vaart'];
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Fietspad', 'conditions' => ['textContains' => 'fietspad'], 'effect' => 'in-scope', 'order' => 1]);
		$rules->save(caseId: 'case-x', input: ['name' => 'Geen fietspad', 'conditions' => ['textNotContains' => 'fietspad'], 'effect' => 'out-of-scope', 'order' => 2]);

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(['Fietspad' => 1, 'Geen fietspad' => 0], $applied['counts']);
		$this->assertSame([], $this->reviewOf(id: 'doc-none'));
	}//end testADocumentWithoutTextNeverMatchesATextCondition()

	/**
	 * The scenario: "Mail van de projectleider" takes the custodian from the provenance and needs the text too.
	 *
	 * @spec openspec/specs/document-review/spec.md#a-rule-takes-a-custodian-from-the-provenance
	 *
	 * @return void
	 */
	public function testARuleTakesACustodianFromTheProvenanceAndNeedsTheText(): void {
		$this->document(id: 'doc-fietspad', provenance: ['custodian' => 'A. de Wit'], record: ['fileId' => 21]);
		$this->document(id: 'doc-zonder-tekst', provenance: ['custodian' => 'A. de Wit'], record: ['fileId' => 22]);
		$this->texts = [21 => 'Overleg over het fietspad langs de Vaart'];
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Mail van de projectleider', 'conditions' => ['custodian' => 'A. de Wit', 'textContains' => 'fietspad'], 'effect' => 'in-scope']);

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(['Mail van de projectleider' => 1], $applied['counts']);
		$review = $this->reviewOf(id: 'doc-fietspad');
		$this->assertSame('in-scope', $review['relevance']);
		$this->assertSame('Mail van de projectleider', $review['rule']);
		$this->assertSame([], $this->reviewOf(id: 'doc-zonder-tekst'), 'a document without extracted text is left unmarked');
	}//end testARuleTakesACustodianFromTheProvenanceAndNeedsTheText()

	/**
	 * Custodian, source system, file type and a date range read the provenance and the record together.
	 *
	 * @return void
	 */
	public function testARuleReadsProvenanceTypeAndDate(): void {
		$this->document(id: 'doc-old', provenance: ['source' => 'sharepoint', 'custodian' => 'A. de Wit'], record: ['format' => 'application/pdf', 'creatiedatum' => '2024-06-01']);
		$this->document(id: 'doc-new', provenance: ['source' => 'sharepoint', 'custodian' => 'A. de Wit'], record: ['format' => 'application/pdf', 'creatiedatum' => '2025-06-01']);
		$this->document(id: 'doc-cal', provenance: ['source' => 'files', 'custodian' => 'A. de Wit'], record: ['format' => 'text/calendar', 'creatiedatum' => '2025-06-01']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Buiten de periode', 'conditions' => ['custodian' => 'A. de Wit', 'sourceSystem' => 'sharepoint', 'mimeType' => 'application/*', 'dateTo' => '2024-12-31'], 'effect' => 'out-of-scope']);

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(1, $applied['marked']);
		$this->assertSame('out-of-scope', $this->reviewOf(id: 'doc-old')['relevance']);
		$this->assertSame([], $this->reviewOf(id: 'doc-new'));
		$this->assertSame([], $this->reviewOf(id: 'doc-cal'));
	}//end testARuleReadsProvenanceTypeAndDate()

	/**
	 * An inactive rule does not run, and without active rules nothing is read.
	 *
	 * @return void
	 */
	public function testAnInactiveRuleDoesNotRun(): void {
		$this->mail(id: 'mail-1', from: 'redactie@nieuwsbrief.example.nl');
		$rules = $this->rules();
		$saved = $rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$rules->save(caseId: 'case-x', input: ['active' => false], ruleId: (string)$saved['id']);

		$this->assertSame(['counts' => [], 'marked' => 0, 'considered' => 0], $rules->apply(caseId: 'case-x'));
		$this->assertSame('Nieuwsbrieven', $rules->forCase(caseId: 'case-x')[0]['name'], 'a change keeps what it does not name');
	}//end testAnInactiveRuleDoesNotRun()

	/**
	 * An incomplete rule, a taken name and another case's rule are refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnIncompleteRuleIsRefused(): void {
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$writes = $this->store->writes;
		$cases = [
			['triage-rule-name-required', ['name' => ' ', 'conditions' => ['custodian' => 'A'], 'effect' => 'in-scope'], 422],
			['triage-rule-effect-required', ['name' => 'X', 'conditions' => ['custodian' => 'A']], 422],
			['triage-rule-condition-required', ['name' => 'X', 'conditions' => [], 'effect' => 'in-scope'], 422],
			['triage-rule-condition-unknown', ['name' => 'X', 'conditions' => ['department' => 'A'], 'effect' => 'in-scope'], 422],
			['triage-rule-name-taken', ['name' => 'Nieuwsbrieven', 'conditions' => ['custodian' => 'A'], 'effect' => 'in-scope'], 409],
		];
		foreach ($cases as [$rule, $input, $status]) {
			try {
				$rules->save(caseId: 'case-x', input: $input);
				$this->fail('Expected '.$rule);
			} catch (RefusedException $e) {
				$this->assertSame($rule, $e->getRule());
				$this->assertSame($status, $e->getStatus());
			}
		}

		try {
			$rules->save(caseId: 'case-y', input: ['active' => false], ruleId: 'generated-1');
			$this->fail('Another case changed the rule.');
		} catch (RefusedException $e) {
			$this->assertSame('triage-rule-unknown', $e->getRule());
			$this->assertSame(404, $e->getStatus());
		}

		$this->assertSame($writes, $this->store->writes);
	}//end testAnIncompleteRuleIsRefused()

	/**
	 * A deleted rule is gone, and the documents it marked keep their marking.
	 *
	 * @return void
	 */
	public function testADeletedRuleLeavesItsMarkings(): void {
		$this->mail(id: 'mail-1', from: 'redactie@nieuwsbrief.example.nl');
		$rules = $this->rules();
		$saved = $rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$rules->apply(caseId: 'case-x');

		$rules->delete(caseId: 'case-x', ruleId: (string)$saved['id']);

		$this->assertSame([], $rules->forCase(caseId: 'case-x'));
		$this->assertSame('Nieuwsbrieven', $this->reviewOf(id: 'mail-1')['rule']);
	}//end testADeletedRuleLeavesItsMarkings()

	/**
	 * A created rule reconciles the case's reviewer access; a change does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-the-people-on-the-case-are-granted-read-and-nobody-else-req-cra-002
	 */
	public function testACreatedRuleReconcilesTheCase(): void {
		$this->access->expects($this->once())->method('reconcile')->with('case-x')->willThrowException(new \RuntimeException('sharing down'));
		$rules = $this->rules();

		$saved = $rules->save(caseId: 'case-x', input: ['name' => 'Nieuwsbrieven', 'conditions' => ['senderDomain' => 'nieuwsbrief.example.nl'], 'effect' => 'out-of-scope']);
		$rules->save(caseId: 'case-x', input: ['order' => 3], ruleId: (string)$saved['id']);

		$this->assertSame(3, $rules->forCase(caseId: 'case-x')[0]['order'], 'a failed reconcile keeps the rule');
	}//end testACreatedRuleReconcilesTheCase()

	/**
	 * A review a rule creates is shared with the people on the case; a review it only changes is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-the-people-on-the-case-are-granted-read-and-nobody-else-req-cra-002
	 */
	public function testApplySharesTheReviewsItCreates(): void {
		$this->document(id: 'doc-new', provenance: ['custodian' => 'A. de Wit']);
		$this->document(id: 'doc-known', provenance: ['custodian' => 'A. de Wit'], review: ['relevance' => 'unmarked']);
		$this->document(id: 'doc-other', provenance: ['custodian' => 'B. Jansen']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Persoon', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'out-of-scope']);
		$told = [];
		$this->access->method('reconcileAfterCreate')->willReturnCallback(
			static function (string $caseId, int $created) use (&$told): array {
				$told[] = [$caseId, $created];
				return ['status' => 'reconciled', 'granted' => 0, 'revoked' => 0, 'refused' => 0];
			}
		);

		$this->assertSame(2, $rules->apply(caseId: 'case-x')['marked']);
		$this->assertSame(0, $rules->apply(caseId: 'case-x')['marked']);

		$this->assertSame([['case-x', 1], ['case-x', 0]], $told, 'one review was created, the other already existed');
	}//end testApplySharesTheReviewsItCreates()

	/**
	 * A review is private to the case, so the caller may read none: a reviewer's marking still
	 * stands against a rule, and a rule makes no second review for a document that has one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-rule-of-the-case-reads-the-whole-case-req-cra-011
	 */
	public function testApplyHonoursReviewsTheCallerCannotRead(): void {
		$this->document(id: 'doc-in', provenance: ['custodian' => 'A. de Wit'], review: ['relevance' => 'in-scope', 'relevanceSource' => 'reviewer']);
		$this->document(id: 'doc-open', provenance: ['custodian' => 'A. de Wit'], review: ['relevance' => 'unmarked']);
		$rules = $this->rules();
		$rules->save(caseId: 'case-x', input: ['name' => 'Persoon', 'conditions' => ['custodian' => 'A. de Wit'], 'effect' => 'out-of-scope']);
		$this->store->hiddenFromCaller = ['documentReview'];

		$applied = $rules->apply(caseId: 'case-x');

		$this->assertSame(1, $applied['marked']);
		$this->assertSame('in-scope', $this->reviewOf(id: 'doc-in')['relevance']);
		$this->assertCount(2, $this->store->all('documentReview'), 'no second review for a document that has one');
		$this->assertSame(1, $rules->forCase(caseId: 'case-x')[0]['decided']);
	}//end testApplyHonoursReviewsTheCallerCannotRead()
	/**
	 * A rule keeps its own name when changed, gets the next order by default, and stays active unless switched off.
	 *
	 * @return void
	 */
	public function testARuleKeepsItsNameAndGetsItsOrderAndActivity(): void {
		$rules = $this->rules();
		$first = $rules->save(caseId: 'case-x', input: ['name' => ' Eerste ', 'conditions' => ['custodian' => 'A'], 'effect' => 'in-scope']);
		$second = $rules->save(caseId: 'case-x', input: ['name' => 'Tweede', 'conditions' => ['custodian' => 'B'], 'effect' => 'out-of-scope', 'order' => '7', 'active' => 0]);

		$this->assertSame('Eerste', $first['name']);
		$this->assertSame(1, $first['order']);
		$this->assertTrue($first['active']);
		$this->assertSame(7, $second['order']);
		$this->assertTrue($second['active']);

		$renamed = $rules->save(caseId: 'case-x', input: ['name' => 'Eerste', 'order' => 'first', 'active' => false], ruleId: (string)$first['id']);
		$this->assertSame('Eerste', $renamed['name']);
		$this->assertSame(3, $renamed['order'], 'An order that is not a number falls back to after the last rule.');
		$this->assertFalse($renamed['active']);

		$third = $rules->save(caseId: 'case-x', input: ['name' => 'Derde', 'conditions' => ['custodian' => 'C'], 'effect' => 'in-scope', 'order' => null]);
		$this->assertSame(3, $third['order']);
	}//end testARuleKeepsItsNameAndGetsItsOrderAndActivity()

	/**
	 * Without a rule schema no rule is listed, and saving one is refused as unavailable.
	 *
	 * @return void
	 */
	public function testWithoutARuleSchemaRulesAreUnavailable(): void {
		$this->store->seed(schema: 'triageRule', uuid: 'rule-1', row: ['case' => 'case-x', 'name' => 'Nieuwsbrieven']);
		$rules = $this->rules(overrides: ['triage_rule_schema' => '']);

		$this->assertSame([], $rules->forCase(caseId: 'case-x'));

		try {
			$rules->save(caseId: 'case-x', input: ['name' => 'Spam', 'conditions' => ['senderDomain' => 'spam.example'], 'effect' => 'out-of-scope']);
			$this->fail('A rule without a schema must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame('triage-rule-unavailable', $e->getRule());
			$this->assertSame(503, $e->getStatus());
			$this->assertSame('The triage rules cannot be stored or applied, so nothing was marked.', $e->getSentence());
			$this->assertNull($e->getPrevious());
		}
	}//end testWithoutARuleSchemaRulesAreUnavailable()

	/**
	 * A rule the register refuses to write is refused as unavailable, with the cause.
	 *
	 * @return void
	 */
	public function testARuleTheRegisterCannotWriteIsRefused(): void {
		$this->store->refusedSchemas = ['triageRule'];

		try {
			$this->rules()->save(caseId: 'case-x', input: ['name' => 'Spam', 'conditions' => ['senderDomain' => 'spam.example'], 'effect' => 'out-of-scope']);
			$this->fail('A rule the register refuses must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame('triage-rule-unavailable', $e->getRule());
			$this->assertSame(503, $e->getStatus());
			$this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
		}

		$this->assertSame([], $this->store->all('triageRule'));
	}//end testARuleTheRegisterCannotWriteIsRefused()

	/**
	 * A delete the register fails is refused as unavailable, and the rule stays.
	 *
	 * @return void
	 */
	public function testADeleteTheRegisterFailsIsRefused(): void {
		$this->store = new class extends InMemoryRegister {
			/**
			 * A delete that always fails.
			 *
			 * @param int|string $register Ignored.
			 * @param int|string $schema   Ignored.
			 * @param string     $uuid     Ignored.
			 *
			 * @return bool Never.
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				$register = $deletion->target->register ?? '';
				$schema = $deletion->target->schema ?? '';
				$uuid = $deletion->uuid ?? '';
				throw new \RuntimeException('Delete refused');
			}//end deleteObject()
		};
		$this->store->seed(schema: 'triageRule', uuid: 'rule-1', row: ['case' => 'case-x', 'name' => 'Nieuwsbrieven']);

		try {
			$this->rules()->delete(caseId: 'case-x', ruleId: 'rule-1');
			$this->fail('A failed delete must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame('triage-rule-unavailable', $e->getRule());
			$this->assertSame(503, $e->getStatus());
			$this->assertSame('Delete refused', $e->getPrevious()?->getMessage());
		}

		$this->assertCount(1, $this->store->all('triageRule'));
	}//end testADeleteTheRegisterFailsIsRefused()
}//end class
