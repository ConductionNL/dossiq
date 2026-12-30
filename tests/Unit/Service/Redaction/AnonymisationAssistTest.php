<?php

/**
 * AnonymisationAssist Unit Tests.
 *
 * Covers the properties the woo-llm-anonymisation feature is built around:
 * the rules-floor merge invariant (an LLM proposal can only ADD spans, never
 * remove/shrink a rule-detected one), fail-closed behaviour on any Hermiq
 * failure, rules-only behaviour when the LLM assist is unavailable, and that
 * every proposal call is recorded through the existing AiAuditService audit sink.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-3-2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Redaction;

use OCA\Dossiq\Service\Ai\AiAuditService;
use OCA\Dossiq\Service\AiService;
use OCA\Dossiq\Service\Assistant\HermiqAnonymisationClient;
use OCA\Dossiq\Service\Assistant\HermiqAssistantException;
use OCA\Dossiq\Service\Redaction\AnonymisationAssist;
use OCA\Dossiq\Review\DocumentAssessments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Redaction\AnonymisationAssist::class)]
#[UsesClass(\OCA\Dossiq\Service\Redaction\RulesFloorProposal::class)]
#[UsesClass(\OCA\Dossiq\Service\Assistant\HermiqAssistantException::class)]
#[UsesClass(\OCA\Dossiq\Service\OversightDecision::class)]
class AnonymisationAssistTest extends TestCase {
	/**
	 * @var AiService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private AiService $aiService;

	/**
	 * @var AiAuditService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private AiAuditService $auditService;

	/**
	 * @var HermiqAnonymisationClient|\PHPUnit\Framework\MockObject\MockObject
	 */
	private HermiqAnonymisationClient $hermiqClient;

	/**
	 * @var DocumentAssessments|\PHPUnit\Framework\MockObject\MockObject
	 */
	private DocumentAssessments $assessmentService;

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up fresh mocks before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->aiService = $this->createMock(AiService::class);
		$this->auditService = $this->createMock(AiAuditService::class);
		$this->hermiqClient = $this->createMock(HermiqAnonymisationClient::class);
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		// findAssessment()/saveRedactionProposal() must see an existing,
		// already-classified assessment record (assess-first business rule).
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'documentRef' => 'doc-1',
			'caseRef' => 'case-1',
			'classification' => 'deels_openbaar',
		]);
		$this->assessmentService->method('saveRedactionProposal')->willReturnCallback(
			static fn (string $caseId, string $documentRef, array $proposal): array => [
				'id' => 'assessment-1',
				'documentRef' => $documentRef,
				'caseRef' => $caseId,
				'classification' => 'deels_openbaar',
				'redactionProposal' => $proposal,
			]
		);
	}//end setUp()

	/**
	 * Build the service wired to the current mocks.
	 *
	 * @return AnonymisationAssist
	 */
	private function service(): AnonymisationAssist {
		return new AnonymisationAssist(
			aiService: $this->aiService,
			auditService: $this->auditService,
			hermiqClient: $this->hermiqClient,
			assessmentService: $this->assessmentService,
			logger: $this->logger,
		);
	}//end service()

	/**
	 * Empty text is rejected before any collaborator is touched.
	 *
	 * @return void
	 */
	public function testEmptyTextIsRejected(): void {
		$this->hermiqClient->expects($this->never())->method('isAvailable');

		$this->expectException(\InvalidArgumentException::class);

		$this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: '  ', userId: 'alice');
	}//end testEmptyTextIsRejected()

	/**
	 * Oversized text is rejected.
	 *
	 * @return void
	 */
	public function testOversizedTextIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: str_repeat('a', 12001),
			userId: 'alice'
		);
	}//end testOversizedTextIsRejected()

	/**
	 * A document without an existing assessment cannot receive a proposal
	 * (assess-first business rule).
	 *
	 * @return void
	 */
	public function testUnassessedDocumentIsRejected(): void {
		// DocumentAssessments::saveRedactionProposal() is the
		// canonical place the assess-first business rule is enforced
		// (DocumentAssessmentsTest::testSaveRedactionProposalThrowsWhenNotYetAssessed
		// covers its real logic); here we assert the orchestrating service
		// propagates that failure rather than swallowing it.
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn(null);
		$this->assessmentService->method('saveRedactionProposal')->willThrowException(
			new \RuntimeException('Document doc-1 must be assessed before requesting redaction assistance')
		);
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([]);
		$this->hermiqClient->method('isAvailable')->willReturn(false);

		$this->expectException(\RuntimeException::class);

		$this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: 'Jan Jansen', userId: 'alice');
	}//end testUnassessedDocumentIsRejected()

	/**
	 * When Hermiq is unavailable, the proposal is rules-only and the LLM
	 * client's detectPii() is never called.
	 *
	 * @return void
	 */
	public function testFeatureGateAbsentReturnsRulesOnly(): void {
		$ruleSpans = [['start' => 0, 'end' => 3, 'category' => 'bsn', 'text' => 'Jan']];
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn($ruleSpans);
		$this->hermiqClient->method('isAvailable')->willReturn(false);
		$this->hermiqClient->expects($this->never())->method('detectPii');

		$result = $this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: 'Jan is hier',
			userId: 'alice'
		);

		$this->assertSame('rules_only', $result['source']);
		$this->assertFalse($result['llmAvailable']);
		$this->assertCount(1, $result['spans']);
		$this->assertSame('pending_review', $result['status']);
	}//end testFeatureGateAbsentReturnsRulesOnly()

	/**
	 * FAIL-CLOSED: when Hermiq is available but the call fails (error,
	 * timeout, guardrail block — all surface as HermiqAssistantException),
	 * the proposal falls back to rules-only with a clear signal — it is
	 * NEVER left without a result and NEVER silently treated as
	 * "anonymised".
	 *
	 * @return void
	 */
	public function testHermiqFailureFallsBackToRulesOnly(): void {
		$ruleSpans = [['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782']];
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn($ruleSpans);
		$this->hermiqClient->method('isAvailable')->willReturn(true);
		$this->hermiqClient->method('detectPii')->willThrowException(
			new HermiqAssistantException(message: 'hermiq_unreachable', statusCode: 503)
		);

		$result = $this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: 'BSN 123456782',
			userId: 'alice'
		);

		$this->assertSame('rules_only_fallback', $result['source']);
		$this->assertTrue($result['llmAvailable']);
		$this->assertArrayHasKey('llmError', $result);
		$this->assertCount(1, $result['spans']);
		$this->assertSame('pending_review', $result['status']);
	}//end testHermiqFailureFallsBackToRulesOnly()

	/**
	 * RULES FLOOR INVARIANT: every rule-detected span is present, unchanged,
	 * in the merged proposal — regardless of what the LLM returned. Here the
	 * LLM returns spans that overlap/duplicate the rule spans in ways that
	 * could be (mis)construed as "correcting" them; the merge must still
	 * carry every original rule span through untouched.
	 *
	 * @return void
	 */
	public function testRulesFloorInvariantSurvivesAdversarialLlmSpans(): void {
		$ruleSpans = [
			['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782'],
			['start' => 20, 'end' => 30, 'category' => 'phone', 'text' => '0612345678'],
		];
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn($ruleSpans);
		$this->hermiqClient->method('isAvailable')->willReturn(true);

		// Adversarial LLM response: an EMPTY spans array (as if the model
		// decided nothing needs redaction) plus one legitimate NEW span the
		// regex can't catch (a person's name).
		$this->hermiqClient->method('detectPii')->willReturn([
			'spans' => [
				['start' => 40, 'end' => 50, 'category' => 'person', 'confidence' => 'high'],
			],
			'usage' => [],
		]);

		$result = $this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: str_pad('', 60, 'x'),
			userId: 'alice'
		);

		$this->assertSame('rules_plus_llm', $result['source']);

		$ruleSpansInResult = array_values(array_filter(
			$result['spans'],
			static fn (array $span): bool => $span['source'] === 'rule'
		));
		$this->assertCount(2, $ruleSpansInResult, 'Both rule spans must survive the merge, untouched.');
		$this->assertSame(0, $ruleSpansInResult[0]['start']);
		$this->assertSame(9, $ruleSpansInResult[0]['end']);
		$this->assertSame('bsn', $ruleSpansInResult[0]['category']);
		$this->assertSame(20, $ruleSpansInResult[1]['start']);
		$this->assertSame('phone', $ruleSpansInResult[1]['category']);

		// The LLM's genuinely new span is also present.
		$llmSpansInResult = array_values(array_filter(
			$result['spans'],
			static fn (array $span): bool => $span['source'] === 'llm'
		));
		$this->assertCount(1, $llmSpansInResult);
		$this->assertSame('person', $llmSpansInResult[0]['category']);
	}//end testRulesFloorInvariantSurvivesAdversarialLlmSpans()

	/**
	 * The merged proposal's rule spans, in order.
	 *
	 * @param array $result The proposal.
	 *
	 * @return array The spans whose source is the rules floor.
	 */
	private static function ruleSpansOf(array $result): array {
		return array_values(array_filter($result['spans'], static fn (array $span): bool => $span['source'] === 'rule'));
	}//end ruleSpansOf()

	/**
	 * An LLM answer with no spans at all leaves both rule spans in the proposal, unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-llm-anonymisation/spec.md#scenario-the-llm-assisted-layer-returns-no-spans-at-all
	 */
	public function testAnEmptyLlmAnswerKeepsBothRuleSpans(): void {
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([
			['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782'],
			['start' => 20, 'end' => 30, 'category' => 'phone', 'text' => '0612345678'],
		]);
		$this->hermiqClient->method('isAvailable')->willReturn(true);
		$this->hermiqClient->method('detectPii')->willReturn(['spans' => [], 'usage' => []]);

		$result = $this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: str_pad('', 60, 'x'), userId: 'alice');

		$rules = self::ruleSpansOf(result: $result);
		$this->assertSame(
			expected: [[0, 9, 'bsn'], [20, 30, 'phone']],
			actual: array_map(static fn (array $span): array => [$span['start'], $span['end'], $span['category']], $rules)
		);
		$this->assertCount(expectedCount: 2, haystack: $result['spans']);
	}//end testAnEmptyLlmAnswerKeepsBothRuleSpans()

	/**
	 * An LLM span overlapping a rule span is added beside it; the rule span stays at [0,9).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-llm-anonymisation/spec.md#scenario-the-llm-assisted-layer-returns-a-span-overlapping-a-rule-span
	 */
	public function testAnOverlappingLlmSpanLeavesTheRuleSpanUnchanged(): void {
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([
			['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782'],
		]);
		$this->hermiqClient->method('isAvailable')->willReturn(true);
		$this->hermiqClient->method('detectPii')->willReturn([
			'spans' => [['start' => 2, 'end' => 14, 'category' => 'person', 'confidence' => 'high']],
			'usage' => [],
		]);

		$result = $this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: str_pad('', 60, 'x'), userId: 'alice');

		$rules = self::ruleSpansOf(result: $result);
		$this->assertCount(expectedCount: 1, haystack: $rules);
		$this->assertSame(expected: [0, 9, 'bsn'], actual: [$rules[0]['start'], $rules[0]['end'], $rules[0]['category']]);
		$llm = array_values(array_filter($result['spans'], static fn (array $span): bool => $span['source'] === 'llm'));
		$this->assertSame(
			expected: [[2, 14, 'person']],
			actual: array_map(static fn (array $span): array => [$span['start'], $span['end'], $span['category']], $llm)
		);
	}//end testAnOverlappingLlmSpanLeavesTheRuleSpanUnchanged()

	/**
	 * A malformed LLM span (missing fields, out-of-range offsets) is
	 * silently dropped, never trusted, and never allowed to affect the rule
	 * spans.
	 *
	 * @return void
	 */
	public function testMalformedLlmSpansAreDropped(): void {
		$ruleSpans = [['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782']];
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn($ruleSpans);
		$this->hermiqClient->method('isAvailable')->willReturn(true);
		$this->hermiqClient->method('detectPii')->willReturn([
			'spans' => [
				['start' => -1, 'end' => 5, 'category' => 'person'],
				['start' => 5, 'end' => 5, 'category' => 'person'],
				['start' => 5, 'category' => 'person'],
				['category' => 'person'],
			],
			'usage' => [],
		]);

		$result = $this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: 'BSN 123456782',
			userId: 'alice'
		);

		$this->assertCount(1, $result['spans'], 'Every malformed LLM span must be dropped.');
		$this->assertSame('rule', $result['spans'][0]['source']);
	}//end testMalformedLlmSpansAreDropped()

	/**
	 * An exact-duplicate LLM span (same start/end/category as a rule span)
	 * is not double-counted.
	 *
	 * @return void
	 */
	public function testExactDuplicateLlmSpanIsNotDoubleCounted(): void {
		$ruleSpans = [['start' => 0, 'end' => 9, 'category' => 'bsn', 'text' => '123456782']];
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn($ruleSpans);
		$this->hermiqClient->method('isAvailable')->willReturn(true);
		$this->hermiqClient->method('detectPii')->willReturn([
			'spans' => [['start' => 0, 'end' => 9, 'category' => 'bsn', 'confidence' => 'high']],
			'usage' => [],
		]);

		$result = $this->service()->proposeSpans(
			caseId: 'case-1',
			documentRef: 'doc-1',
			text: 'BSN 123456782',
			userId: 'alice'
		);

		$this->assertCount(1, $result['spans']);
	}//end testExactDuplicateLlmSpanIsNotDoubleCounted()

	/**
	 * Every proposeSpans() call records an audit entry through the existing
	 * AiAuditService sink, regardless of outcome (rules-only, LLM failure, or
	 * full merge).
	 *
	 * @return void
	 */
	public function testEveryProposalCallRecordsAuditEntry(): void {
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([]);
		$this->hermiqClient->method('isAvailable')->willReturn(false);

		$capturedEntry = null;
		$this->auditService->expects($this->once())->method('recordAssistantAuditEntry')->willReturnCallback(
			function (array $entry) use (&$capturedEntry): void {
				$capturedEntry = $entry;
			}
		);

		$this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: 'clean text', userId: 'alice');

		$this->assertSame('anonymisation', $capturedEntry['type']);
		$this->assertSame('proposal', $capturedEntry['action']);
		$this->assertSame('case-1', $capturedEntry['caseId']);
		$this->assertSame('doc-1', $capturedEntry['documentId']);
		$this->assertSame('alice', $capturedEntry['userId']);
		// Raw document text must NEVER be recorded verbatim in the audit trail.
		$this->assertStringNotContainsString('clean text', $capturedEntry['prompt']);
	}//end testEveryProposalCallRecordsAuditEntry()

	/**
	 * reviewProposal() rejects an invalid decision value.
	 *
	 * @return void
	 */
	public function testReviewProposalRejectsInvalidDecision(): void {
		$this->expectException(\InvalidArgumentException::class);

		$this->service()->reviewProposal(
			caseId: 'case-1',
			documentRef: 'doc-1',
			decision: 'maybe',
			reviewerId: 'bob'
		);
	}//end testReviewProposalRejectsInvalidDecision()

	/**
	 * reviewProposal() throws when there is no pending proposal to review.
	 *
	 * @return void
	 */
	public function testReviewProposalThrowsWhenNoPendingProposal(): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
		]);

		$this->expectException(\RuntimeException::class);

		$this->service()->reviewProposal(
			caseId: 'case-1',
			documentRef: 'doc-1',
			decision: 'approve',
			reviewerId: 'bob'
		);
	}//end testReviewProposalThrowsWhenNoPendingProposal()

	/**
	 * A proposal already reviewed is not reviewed again: nothing is saved, and the refusal names the document.
	 *
	 * @return void
	 */
	public function testAReviewedProposalIsNotReviewedAgain(): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'redactionProposal' => ['status' => 'approved', 'spans' => []],
		]);
		$this->assessmentService->expects($this->never())->method('saveRedactionProposal');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('No pending redaction proposal found for document doc-1 in case case-1');

		$this->service()->reviewProposal(caseId: 'case-1', documentRef: 'doc-1', decision: 'reject', reviewerId: 'bob');
	}//end testAReviewedProposalIsNotReviewedAgain()

	/**
	 * On approve, the reviewed spans are recorded on the proposal; the
	 * assist never writes a redacted copy itself.
	 *
	 * @return void
	 */
	public function testApproveRecordsTheReviewedSpans(): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'documentRef' => 'doc-1',
			'caseRef' => 'case-1',
			'redactionProposal' => [
				'status' => 'pending_review',
				'spans' => [['start' => 0, 'end' => 9, 'category' => 'bsn', 'source' => 'rule']],
			],
		]);
		$this->assessmentService->method('saveRedactionProposal')->willReturnCallback(
			static fn (string $caseId, string $documentRef, array $proposal): array => [
				'redactionProposal' => $proposal,
			]
		);

		$result = $this->service()->reviewProposal(
			caseId: 'case-1',
			documentRef: 'doc-1',
			decision: 'approve',
			reviewerId: 'bob'
		);

		$this->assertSame('approved', $result['status']);
		$this->assertSame('bob', $result['reviewedBy']);
		$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T/', string: (string)($result['reviewedAt'] ?? ''));
		$this->assertSame([['start' => 0, 'end' => 9, 'category' => 'bsn', 'source' => 'rule']], $result['approvedSpans']);
	}//end testApproveRecordsTheReviewedSpans()

	/**
	 * On reject, the proposal is marked rejected and carries no approved spans.
	 *
	 * @return void
	 */
	public function testRejectRecordsNoApprovedSpans(): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'documentRef' => 'doc-1',
			'caseRef' => 'case-1',
			'redactionProposal' => ['status' => 'pending_review', 'spans' => []],
		]);
		$this->assessmentService->method('saveRedactionProposal')->willReturnCallback(
			static fn (string $caseId, string $documentRef, array $proposal): array => [
				'redactionProposal' => $proposal,
			]
		);

		$result = $this->service()->reviewProposal(
			caseId: 'case-1',
			documentRef: 'doc-1',
			decision: 'reject',
			reviewerId: 'bob'
		);

		$this->assertSame('rejected', $result['status']);
		$this->assertArrayNotHasKey('approvedSpans', $result);
	}//end testRejectRecordsNoApprovedSpans()

	/**
	 * Build an assessment mock holding one pending proposal.
	 *
	 * @param array<int, array<string, mixed>> $spans The proposed spans.
	 *
	 * @return void
	 */
	private function withPendingProposal(array $spans): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'documentRef' => 'doc-1',
			'caseRef' => 'case-1',
			'redactionProposal' => [
				'status' => 'pending_review',
				'spans' => $spans,
				'proposedBy' => 'carol',
				'proposedAt' => '2026-10-20T09:00:00+00:00',
			],
		]);
		$this->assessmentService->method('saveRedactionProposal')->willReturnCallback(
			static fn (string $caseId, string $documentRef, array $proposal): array => [
				'redactionProposal' => $proposal,
			]
		);
	}//end withPendingProposal()

	/**
	 * Approving the proposal as-is reports it accepted; approving edited spans
	 * reports it modified with the spans used; rejecting reports it rejected.
	 *
	 * @param string     $decision The review decision.
	 * @param array|null $edited   Edited spans, or null.
	 * @param string     $expected The reported user action.
	 *
	 * @return void
	 */
	#[DataProvider('reviewReportProvider')]
	public function testReviewReportsTheDecisionToOversight(string $decision, ?array $edited, string $expected): void {
		$spans = [['start' => 0, 'end' => 9, 'category' => 'bsn', 'source' => 'rule']];
		$this->withPendingProposal(spans: $spans);
		$this->auditService->expects($this->once())
			->method('recordUserAction')
			->with(
				[
					'caseId' => 'case-1',
					'type' => 'extraction',
					'userAction' => $expected,
					'suggestion' => ['spans' => $spans],
					'actualValue' => $expected === 'modified' ? ['spans' => $edited] : null,
					'reason' => null,
					'userId' => 'bob',
				],
				$this->callback(static fn (array $context): bool => $context['documentId'] === 'doc-1')
			);

		$this->service()->reviewProposal(
			caseId: 'case-1',
			documentRef: 'doc-1',
			decision: $decision,
			reviewerId: 'bob',
			editedSpans: $edited
		);
	}//end testReviewReportsTheDecisionToOversight()

	/**
	 * Review decisions and what they report.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function reviewReportProvider(): array {
		return [
			'approved as proposed' => ['approve', null, 'accepted'],
			'approved edited' => ['approve', [['start' => 0, 'end' => 4, 'category' => 'bsn', 'source' => 'rule']], 'modified'],
			'rejected' => ['reject', null, 'rejected'],
		];
	}//end reviewReportProvider()

	/**
	 * A new proposal over a still-pending one reports the old one unused,
	 * superseded, for the person it was shown to.
	 *
	 * @return void
	 */
	public function testNewProposalReportsThePendingOneSuperseded(): void {
		$this->withPendingProposal(spans: []);
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([]);
		$this->auditService->expects($this->once())
			->method('recordUserAction')
			->with(
				[
					'caseId' => 'case-1',
					'type' => 'extraction',
					'userAction' => 'ignored',
					'suggestion' => ['spans' => []],
					'actualValue' => null,
					'reason' => null,
					'userId' => 'carol',
				],
				$this->callback(static fn (array $context): bool => $context['unusedBecause'] === 'superseded')
			);

		$this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: 'Some text', userId: 'dave');
	}//end testNewProposalReportsThePendingOneSuperseded()

	/**
	 * The oversight context of a review names the model, document and suggestion.
	 *
	 * @return void
	 */
	public function testAReviewReportsTheFullOversightContext(): void {
		$this->withPendingProposal(spans: []);
		$this->auditService->expects($this->once())
			->method('recordUserAction')
			->with(
				[
					'caseId' => 'case-1',
					'type' => 'extraction',
					'userAction' => 'accepted',
					'suggestion' => ['spans' => []],
					'actualValue' => null,
					'reason' => null,
					'userId' => 'bob',
				],
				[
					'unusedBecause' => '',
					'model' => 'hermiq',
					'documentId' => 'doc-1',
					'suggestionId' => 'doc-1@2026-10-20T09:00:00+00:00',
				]
			);

		$this->service()->reviewProposal(caseId: 'case-1', documentRef: 'doc-1', decision: 'approve', reviewerId: 'bob');
	}//end testAReviewReportsTheFullOversightContext()

	/**
	 * A superseded proposal without a proposer is reported for the person asking anew.
	 *
	 * @return void
	 */
	public function testASupersededProposalWithoutAProposerIsReportedForTheAsker(): void {
		$this->assessmentService = $this->createMock(DocumentAssessments::class);
		$this->assessmentService->method('findAssessment')->willReturn([
			'id' => 'assessment-1',
			'documentRef' => 'doc-1',
			'caseRef' => 'case-1',
			'redactionProposal' => ['status' => 'pending_review', 'spans' => [['start' => 1, 'end' => 2]]],
		]);
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([]);
		$this->auditService->expects($this->once())
			->method('recordUserAction')
			->with(
				[
					'caseId' => 'case-1',
					'type' => 'extraction',
					'userAction' => 'ignored',
					'suggestion' => ['spans' => [['start' => 1, 'end' => 2]]],
					'actualValue' => null,
					'reason' => null,
					'userId' => 'dave',
				],
				[
					'unusedBecause' => 'superseded',
					'model' => 'hermiq',
					'documentId' => 'doc-1',
					'suggestionId' => 'doc-1@',
				]
			);

		$this->service()->proposeSpans(caseId: 'case-1', documentRef: 'doc-1', text: 'Some text', userId: 'dave');
	}//end testASupersededProposalWithoutAProposerIsReportedForTheAsker()
}//end class
