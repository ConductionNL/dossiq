<?php

/**
 * Unit tests for the Woo review controller.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DocumentReviewController;
use OCA\Dossiq\Controller\Support\ReviewCaseCaller;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\ReviewBatches;
use OCA\Dossiq\Review\ReviewConfiguration;
use OCA\Dossiq\Review\ReviewSummary;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Relevance and the summary through the real reviews, summary and assessment service.
 *
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
#[CoversClass(\OCA\Dossiq\Controller\DocumentReviewController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ReviewCaseCaller::class)]
#[CoversClass(\OCA\Dossiq\Review\ReviewSummary::class)]
#[CoversClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[CoversClass(\OCA\Dossiq\Review\ReviewBatches::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewBatchStore::class)]
#[CoversClass(\OCA\Dossiq\Review\PagesSeen::class)]
#[CoversClass(\OCA\Dossiq\Review\ReviewConfiguration::class)]
#[UsesClass(\OCA\Dossiq\Review\OutstandingDocuments::class)]
#[UsesClass(\OCA\Dossiq\Review\DisclosureAssessmentValidator::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewDepth::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentAssessments::class)]
#[UsesClass(\OCA\Dossiq\Service\AssessmentBatchTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\PartlyPublicRows::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureCaseDocuments::class)]
#[UsesClass(\OCA\Dossiq\Disclosure\DisclosureRefusalGrounds::class)]
#[UsesClass(\OCA\Dossiq\Review\BatchSelection::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewWrites::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore::class)]
#[UsesClass(\OCA\Dossiq\Review\CaseAssessmentRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Custody\DossierRegister::class)]
#[UsesClass(\OCA\Dossiq\Review\CaseDocumentScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentBatchWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\AssessmentRecords::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Review\RelevanceReading::class)]
class DocumentReviewControllerTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * How many created records each reconcile after a write was told about.
	 *
	 * @var list<int>
	 */
	private array $shared = [];

	/**
	 * Seed the ten-document fixture: 6 in scope, 3 out, 1 unmarked, 4 in-scope ones assessed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$marks = ['in-scope', 'in-scope', 'in-scope', 'in-scope', 'in-scope', 'in-scope', 'out-of-scope', 'out-of-scope', 'out-of-scope', 'unmarked'];
		$verdicts = ['openbaar', 'openbaar', 'deels_openbaar', 'niet_openbaar'];
		foreach ($marks as $n => $relevance) {
			$this->store->seed(schema: 'document', uuid: 'doc-'.$n, row: ['case' => 'case-x']);
			$this->store->seed(schema: 'documentReview', uuid: 'review-'.$n, row: ['case' => 'case-x', 'documentRef' => 'doc-'.$n, 'relevance' => $relevance]);
			if ($n < 4) {
				$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-'.$n, row: ['caseRef' => 'case-x', 'documentRef' => 'doc-'.$n, 'classification' => $verdicts[$n]]);
			}
		}
	}//end setUp()

	/**
	 * The controller for a user with the given access.
	 *
	 * @param bool $read Whether the user may read the case.
	 * @param bool $mutate Whether the user may change the case.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return DocumentReviewController The controller.
	 */
	private function controller(bool $read = true, bool $mutate = true, array $params = []): DocumentReviewController {
		$config = ['register' => 'dossiq', 'document_schema' => 'document', 'woo_assessment_schema' => 'wooDocumentAssessment', 'document_review_schema' => 'documentReview', 'review_batch_schema' => 'reviewBatch', 'case_schema' => 'case', 'case_type_schema' => 'caseType'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$logger = $this->createMock(LoggerInterface::class);
		$reviews = new DocumentRelevance(settingsService: $settings, logger: $logger);
		$assessments = new DocumentAssessments(
			settingsService: $settings,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $logger,
			caseDocuments: null,
			refusalGrounds: null,
			reviews: $reviews
		);
		$guard = $this->createMock(CaseAccessQuestion::class);
		$guard->method('allowsRead')->willReturn($read);
		$guard->method('allowsHandle')->willReturn($mutate);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('reviewer-a');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count, array $parameters = []): string => vsprintf(str_replace('%n', (string)$count, ($count === 1 ? $one : $many)), $parameters)
		);
		$caseDocuments = new DisclosureCaseDocuments(
			settingsService: $settings,
			rootFolder: $this->createMock(originalClassName: IRootFolder::class),
			logger: $logger
		);
		$tasks = $this->createMock(EngineTaskGateway::class);
		$tasks->method('mirrorImport')->willReturn('engine-task-1');
		$access = $this->createConfiguredMock(\OCA\Dossiq\Service\Access\CaseReviewerAccess::class, ['isAdmittedReader' => true]);
		$access->method('reconcileAfterCreate')->willReturnCallback(
			function (string $caseId, int $created): array {
				$this->shared[] = $created;
				return ['status' => 'reconciled', 'granted' => 0, 'revoked' => 0, 'refused' => 0];
			}
		);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);

		return new DocumentReviewController(
			request: $request,
			writes: new \OCA\Dossiq\Review\ReviewWrites(reviews: $reviews, reviewerAccess: $access),
			summary: new ReviewSummary(
				settingsService: $settings,
				reviews: $reviews,
				assessments: $assessments,
				caseDocuments: $caseDocuments,
				configuration: new ReviewConfiguration(settingsService: $settings),
			),
			batches: new ReviewBatches(
				settingsService: $settings,
				reviews: $reviews,
				caseDocuments: $caseDocuments,
				configuration: new ReviewConfiguration(settingsService: $settings),
				tasks: $tasks,
				userManager: $userManager,
				l10n: $l10n,
				reviewerAccess: $access,
				logger: $logger,
			),
			selection: new \OCA\Dossiq\Review\BatchSelection(
				reviews: $reviews,
				provenance: new \OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance(
					store: new \OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore(settingsService: $settings),
					caseDocuments: $caseDocuments,
				),
			),
			caller: new ReviewCaseCaller(userSession: $session, accessGuard: $guard, l10n: $l10n),
			l10n: $l10n,
		);
	}//end controller()

	/**
	 * The scenario: inScope 6, outOfScope 3, unmarked 1, verdicts for 4, outstanding the 2 and the 1.
	 *
	 * @return void
	 */
	public function testTheSummaryReportsRelevanceBesideVerdicts(): void {
		$response = $this->controller()->summary(id: 'case-x');

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(10, $data['documents']);
		$this->assertSame(['unmarked' => 1, 'inScope' => 6, 'outOfScope' => 3], $data['relevance']);
		$this->assertSame(['openbaar' => 2, 'deels_openbaar' => 1, 'niet_openbaar' => 1, 'total' => 4], $data['verdicts']);
		$this->assertEqualsCanonicalizing(['doc-4', 'doc-5', 'doc-9'], $data['outstanding']['documents']);
		$this->assertSame([], $data['unseen']);
	}//end testTheSummaryReportsRelevanceBesideVerdicts()

	/**
	 * The summary says whether the case type switches document review on, so the case page can stay silent otherwise.
	 *
	 * @return void
	 */
	public function testTheSummarySaysWhetherTheCaseTypeEnablesReview(): void {
		$this->assertFalse($this->controller()->summary(id: 'case-x')->getData()['enabled']);

		$this->store->seed(schema: 'caseType', uuid: 'type-woo', row: ['documentReview' => ['enabled' => true]]);
		$this->store->seed(schema: 'case', uuid: 'case-x', row: ['caseType' => 'type-woo']);

		$this->assertTrue($this->controller()->summary(id: 'case-x')->getData()['enabled']);
	}//end testTheSummarySaysWhetherTheCaseTypeEnablesReview()

	/**
	 * A reviewer marks a document, and a rule's marking it changes is recorded as overturned.
	 *
	 * @return void
	 */
	public function testMarkingRecordsTheReviewerAndAnOverturnedRule(): void {
		$this->store->rows['documentReview']['review-7'] += ['relevanceSource' => 'rule', 'rule' => 'Nieuwsbrieven'];

		$response = $this->controller(params: ['relevance' => 'in-scope'])->relevance(id: 'case-x', documentRef: 'doc-7');

		$this->assertSame(200, $response->getStatus());
		$saved = $this->store->rows['documentReview']['review-7'];
		$this->assertSame('in-scope', $saved['relevance']);
		$this->assertSame('reviewer', $saved['relevanceSource']);
		$this->assertSame('Nieuwsbrieven', $saved['overturnedRule']);
		$this->assertSame('reviewer-a', $saved['markedBy']);
		$this->assertCount(10, $this->store->all('documentReview'));
		$this->assertSame([0], $this->shared, 'a review that already existed keeps the grants it has');
	}//end testMarkingRecordsTheReviewerAndAnOverturnedRule()

	/**
	 * A document without a review gets one when it is first marked; an unknown relevance is refused.
	 *
	 * @return void
	 */
	public function testAFirstMarkCreatesTheReviewAndNonsenseIsRefused(): void {
		$this->store->seed(schema: 'document', uuid: 'doc-new', row: ['case' => 'case-x']);

		$this->assertSame(200, $this->controller(params: ['relevance' => 'out-of-scope'])->relevance(id: 'case-x', documentRef: 'doc-new')->getStatus());
		$created = array_values(array_filter($this->store->all('documentReview'), static fn (array $r): bool => $r['documentRef'] === 'doc-new'));
		$this->assertSame('out-of-scope', $created[0]['relevance']);
		$this->assertSame('case-x', $created[0]['case']);
		$this->assertSame([1], $this->shared, 'the new review is shared with the people on the case in the same request');

		$refused = $this->controller(params: ['relevance' => 'maybe'])->relevance(id: 'case-x', documentRef: 'doc-new');
		$this->assertSame(422, $refused->getStatus());
		$this->assertSame('review-relevance-unknown', $refused->getData()['error']);
	}//end testAFirstMarkCreatesTheReviewAndNonsenseIsRefused()

	/**
	 * A user without a grant on the case is refused on both routes, and nothing is written.
	 *
	 * @return void
	 */
	public function testAUserWithoutAGrantOnTheCaseIsRefused(): void {
		$writes = $this->store->writes;

		$this->assertSame(403, $this->controller(read: false, mutate: false)->summary(id: 'case-x')->getStatus());
		$this->assertSame(403, $this->controller(read: true, mutate: false, params: ['relevance' => 'in-scope'])->relevance(id: 'case-x', documentRef: 'doc-1')->getStatus());
		$this->assertSame($writes, $this->store->writes);
	}//end testAUserWithoutAGrantOnTheCaseIsRefused()

	/**
	 * A batch is created through the route, its reviewer gets the task, and the list shows its progress.
	 *
	 * @return void
	 */
	public function testCreateBatchAssignsTheReviewerAndListsProgress(): void {
		$params = ['name' => 'Mail 2025', 'assignee' => 'reviewer-b', 'documents' => ['doc-0', 'doc-1', 'doc-5']];
		$created = $this->controller(params: $params)->createBatch(id: 'case-x');

		$this->assertSame(201, $created->getStatus());
		$this->assertSame('engine-task-1', $created->getData()['batch']['task']);
		$this->assertTrue($created->getData()['taskCreated']);

		$listed = $this->controller()->batches(id: 'case-x')->getData()['results'];
		$this->assertCount(1, $listed);
		$this->assertSame(['assessed' => 2, 'total' => 3], $listed[0]['progress']);
	}//end testCreateBatchAssignsTheReviewerAndListsProgress()

	/**
	 * A document already in an open batch answers 409 naming that batch.
	 *
	 * @return void
	 */
	public function testCreateBatchNamesTheBatchADocumentIsIn(): void {
		$this->controller(params: ['name' => 'Mail 2025', 'assignee' => 'reviewer-b', 'documents' => ['doc-0']])->createBatch(id: 'case-x');

		$refused = $this->controller(params: ['name' => 'Notities', 'assignee' => 'reviewer-a', 'documents' => ['doc-0', 'doc-1']])->createBatch(id: 'case-x');

		$this->assertSame(409, $refused->getStatus());
		$this->assertSame('review-batch-document-taken', $refused->getData()['error']);
		$this->assertSame(['doc-0' => 'Mail 2025'], $refused->getData()['taken']);
		$this->assertCount(1, $this->store->all('reviewBatch'));

		$unknown = $this->controller(params: ['name' => 'Map', 'assignee' => 'reviewer-a', 'filter' => ['department' => 'Verkeer']])->createBatch(id: 'case-x');
		$this->assertSame(422, $unknown->getStatus());
		$this->assertSame('review-batch-filter-unknown', $unknown->getData()['error']);
	}//end testCreateBatchNamesTheBatchADocumentIsIn()

	/**
	 * Creating a batch needs mutation access to the case, listing them needs read access; nothing is written otherwise.
	 *
	 * @return void
	 */
	public function testCreateBatchRefusesWithoutMutationAccess(): void {
		$writes = $this->store->writes;

		$params = ['name' => 'Mail 2025', 'assignee' => 'reviewer-b', 'documents' => ['doc-0']];
		$this->assertSame(403, $this->controller(read: true, mutate: false, params: $params)->createBatch(id: 'case-x')->getStatus());
		$this->assertSame(403, $this->controller(read: false, mutate: false)->batches(id: 'case-x')->getStatus());
		$this->assertSame($writes, $this->store->writes);
	}//end testCreateBatchRefusesWithoutMutationAccess()

	/**
	 * Displayed pages are appended with the reviewer and the time, once per reviewer and page; the first page count sets the required pages.
	 *
	 * @return void
	 */
	public function testPagesSeenAreAppendedWithTheReviewer(): void {
		$this->store->rows['documentReview']['review-4']['depth'] = ['mode' => 'every-page'];

		$first = $this->controller(read: true, mutate: false, params: ['pages' => [1, 2], 'pageCount' => 3])->pagesSeen(id: 'case-x', documentRef: 'doc-4');
		$this->assertSame(200, $first->getStatus());
		$this->assertSame([3], $first->getData()['unseen']);

		$this->controller(params: ['pages' => [2, 3]])->pagesSeen(id: 'case-x', documentRef: 'doc-4');
		$saved = $this->store->rows['documentReview']['review-4'];
		$this->assertSame(3, $saved['pageCount']);
		$this->assertSame([1, 2, 3], $saved['pagesRequired']);
		$this->assertSame([1, 2, 3], array_column($saved['pagesSeen'], 'page'));
		$this->assertSame(['reviewer-a'], array_values(array_unique(array_column($saved['pagesSeen'], 'by'))));
		$this->assertNotEmpty($saved['pagesSeen'][0]['at']);

		$empty = $this->controller(params: ['pages' => []])->pagesSeen(id: 'case-x', documentRef: 'doc-4');
		$this->assertSame(422, $empty->getStatus());
		$this->assertSame('review-pages-required', $empty->getData()['error']);
		$this->assertSame(403, $this->controller(read: false, mutate: false, params: ['pages' => [1]])->pagesSeen(id: 'case-x', documentRef: 'doc-4')->getStatus());
	}//end testPagesSeenAreAppendedWithTheReviewer()

	/**
	 * A review is private to the case, so the caller may read none of them: marking still finds
	 * the document's review instead of making a second one, and the summary still counts the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-rule-of-the-case-reads-the-whole-case-req-cra-011
	 */
	public function testAReviewTheCallerCannotReadIsNotMadeTwiceAndStillCounts(): void {
		$this->store->hiddenFromCaller = ['documentReview'];

		$summary = $this->controller()->summary(id: 'case-x')->getData();
		$this->assertSame(['unmarked' => 1, 'inScope' => 6, 'outOfScope' => 3], $summary['relevance']);
		$this->assertSame(['doc-4', 'doc-5', 'doc-9'], $summary['outstanding']['documents']);

		$this->assertSame(200, $this->controller(params: ['relevance' => 'in-scope'])->relevance(id: 'case-x', documentRef: 'doc-9')->getStatus());
		$this->assertCount(10, $this->store->all('documentReview'), 'no second review for the same document');
		$this->assertSame('in-scope', $this->store->rows['documentReview']['review-9']['relevance']);
		$this->assertSame([0], $this->shared);
	}//end testAReviewTheCallerCannotReadIsNotMadeTwiceAndStillCounts()

	/**
	 * Pages seen on a document that has no review yet create one, and it is shared like any other.
	 *
	 * @return void
	 */
	public function testPagesSeenOnADocumentWithoutAReviewShareTheNewReview(): void {
		$this->store->seed(schema: 'document', uuid: 'doc-new', row: ['case' => 'case-x']);

		$this->assertSame(200, $this->controller(params: ['pages' => [1]])->pagesSeen(id: 'case-x', documentRef: 'doc-new')->getStatus());
		$this->assertSame(200, $this->controller(params: ['pages' => [2]])->pagesSeen(id: 'case-x', documentRef: 'doc-new')->getStatus());

		$this->assertSame([1, 0], $this->shared);
		$this->assertCount(11, $this->store->all('documentReview'));
	}//end testPagesSeenOnADocumentWithoutAReviewShareTheNewReview()
}//end class
