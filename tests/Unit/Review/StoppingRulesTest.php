<?php

/**
 * Unit tests for the Woo stopping rule.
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
use OCA\Dossiq\Service\Access\CaseReviewerAccess;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Review\DocumentRelevance;
use OCA\Dossiq\Review\ReviewWrites;
use OCA\Dossiq\Review\StoppingRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Declaring the stopping rule before review, and only then.
 *
 *
 * @spec openspec/specs/document-review/spec.md#requirement-a-stopping-rule-is-declared-before-review-and-then-fixed-req-wrs-001
 * @spec openspec/changes/archive/2026-11-29-woo-review-recall-and-stopping/tasks.md#1-the-stopping-rule
 */
#[CoversClass(\OCA\Dossiq\Review\StoppingRules::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Review\ReviewWrites::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class StoppingRulesTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Two unmarked documents on case X.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'documentReview', uuid: 'r-1', row: ['case' => 'case-x', 'documentRef' => 'doc-1', 'relevance' => 'unmarked']);
		$this->store->seed(schema: 'documentReview', uuid: 'r-2', row: ['case' => 'case-x', 'documentRef' => 'doc-2', 'relevance' => 'unmarked']);
	}//end setUp()

	/**
	 * The service on the store.
	 *
	 * @param CaseReviewerAccess|null $access The reviewer access, a stub when null.
	 * @param LoggerInterface|null    $logger The logger, a stub when null.
	 *
	 * @return StoppingRules The service.
	 */
	private function rules(?CaseReviewerAccess $access=null, ?LoggerInterface $logger=null): StoppingRules {
		$config = ['register' => 'dossiq', 'document_review_schema' => 'documentReview', 'stopping_rule_schema' => 'stoppingRule'];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));
		$logger = ($logger ?? $this->createMock(originalClassName: LoggerInterface::class));
		$access = ($access ?? $this->createMock(originalClassName: CaseReviewerAccess::class));

		$reviews = new DocumentRelevance(settingsService: $settings, logger: $logger);

		return new StoppingRules(
			settingsService: $settings,
			reviews: $reviews,
			logger: $logger,
			writes: new ReviewWrites(reviews: $reviews, reviewerAccess: $access)
		);
	}//end rules()

	/**
	 * The scenario: with nothing marked, 0.80 at 0.95 is stored with the handler and the time; declaring again replaces it.
	 *
	 * @return void
	 */
	public function testARuleIsDeclaredBeforeReview(): void {
		$rules = $this->rules();
		$this->assertNull($rules->forCase(caseId: 'case-x'));

		$rule = $rules->declare(caseId: 'case-x', targetRecall: 0.8, confidence: 0.95, userId: 'handler-h');

		$this->assertSame(0.8, $rule['targetRecall']);
		$this->assertSame(0.95, $rule['confidence']);
		$this->assertSame('handler-h', $rule['declaredBy']);
		$this->assertNotEmpty($rule['declaredAt']);

		$rules->declare(caseId: 'case-x', targetRecall: 0.9, confidence: 0.99, userId: 'handler-h');
		$this->assertCount(1, $this->store->all('stoppingRule'));
		$this->assertSame(0.9, $rules->forCase(caseId: 'case-x')['targetRecall']);
	}//end testARuleIsDeclaredBeforeReview()

	/**
	 * The scenario: once one document is marked in scope, lowering the target is refused and the rule stays 0.80.
	 *
	 * @return void
	 */
	public function testARuleCannotChangeOnceReviewStarted(): void {
		$rules = $this->rules();
		$rules->declare(caseId: 'case-x', targetRecall: 0.8, confidence: 0.95, userId: 'handler-h');
		$this->store->rows['documentReview']['r-1']['relevance'] = 'in-scope';

		$this->assertTrue($rules->reviewStarted(caseId: 'case-x'));
		try {
			$rules->declare(caseId: 'case-x', targetRecall: 0.7, confidence: 0.95, userId: 'handler-h');
			$this->fail('The stopping rule changed after review started.');
		} catch (RefusedException $e) {
			$this->assertSame('review-stopping-rule-locked', $e->getRule());
			$this->assertSame(409, $e->getStatus());
		}

		$this->assertSame(0.8, $rules->forCase(caseId: 'case-x')['targetRecall']);
	}//end testARuleCannotChangeOnceReviewStarted()

	/**
	 * A target outside 0.5 to 0.99 and a confidence outside 0.90, 0.95, 0.99 are refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnOutOfRangeTargetIsRefused(): void {
		$rules = $this->rules();
		foreach ([[0.4, 0.95], [1.0, 0.95], [0.8, 0.8]] as [$target, $confidence]) {
			try {
				$rules->declare(caseId: 'case-x', targetRecall: $target, confidence: $confidence, userId: 'handler-h');
				$this->fail('Accepted '.$target.' at '.$confidence);
			} catch (RefusedException $e) {
				$this->assertSame('review-stopping-rule-out-of-range', $e->getRule());
				$this->assertSame(422, $e->getStatus());
			}
		}

		$this->assertSame([], $this->store->all('stoppingRule'));
	}//end testAnOutOfRangeTargetIsRefused()

	/**
	 * A declared rule reconciles its case's reviewer access in the same request,
	 * so the assignee the case type grants it to can read and update it.
	 *
	 * @return void
	 */
	public function testADeclaredRuleReconcilesItsCase(): void {
		$access = $this->createMock(originalClassName: CaseReviewerAccess::class);
		$access->expects($this->once())->method('reconcile')->with('case-x')
			->willReturn(['status' => 'reconciled', 'granted' => 1, 'revoked' => 0, 'refused' => 0]);

		$this->rules(access: $access)->declare(caseId: 'case-x', targetRecall: 0.8, confidence: 0.95, userId: 'handler-h');
	}//end testADeclaredRuleReconcilesItsCase()

	/**
	 * A reconcile that fails keeps the stored rule and is logged.
	 *
	 * @return void
	 */
	public function testAFailingReconcileKeepsTheRuleAndIsLogged(): void {
		$access = $this->createMock(originalClassName: CaseReviewerAccess::class);
		$access->method('reconcile')->willThrowException(new \RuntimeException(message: 'grants down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: a stopping rule was stored but the reviewer access of its case could not be reconciled',
			$this->callback(callback: static fn (array $context): bool => $context['case'] === 'case-x' && $context['exception'] === 'grants down')
		);

		$rule = $this->rules(access: $access, logger: $logger)->declare(caseId: 'case-x', targetRecall: 0.8, confidence: 0.95, userId: 'handler-h');

		$this->assertSame(expected: 0.8, actual: $rule['targetRecall']);
		$this->assertCount(expectedCount: 1, haystack: $this->store->all('stoppingRule'));
	}//end testAFailingReconcileKeepsTheRuleAndIsLogged()

	/**
	 * A refused rule is not stored, so nothing is reconciled.
	 *
	 * @return void
	 */
	public function testARefusedRuleReconcilesNothing(): void {
		$access = $this->createMock(originalClassName: CaseReviewerAccess::class);
		$access->expects($this->never())->method('reconcile');

		$this->expectException(exception: RefusedException::class);
		$this->rules(access: $access)->declare(caseId: 'case-x', targetRecall: 0.4, confidence: 0.95, userId: 'handler-h');
	}//end testARefusedRuleReconcilesNothing()
}//end class
