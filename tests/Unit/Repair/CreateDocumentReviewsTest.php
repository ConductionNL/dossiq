<?php

/**
 * Unit tests for the CreateDocumentReviews repair step.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CreateDocumentReviews;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\Dossiq\Review\DocumentRelevance;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every assessed document gets one in-scope review, once.
 *
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
#[CoversClass(\OCA\Dossiq\Repair\CreateDocumentReviews::class)]
#[CoversClass(\OCA\Dossiq\Review\DocumentRelevance::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class CreateDocumentReviewsTest extends TestCase {

	/**
	 * The store.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $store;

	/**
	 * Seed two cases: three assessed documents, one of them already reviewed out of scope.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryRegister();
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-1', row: ['caseRef' => 'case-x', 'documentRef' => 'doc-1', 'classification' => 'openbaar', 'assessedBy' => 'anna', 'assessedAt' => '2026-10-01T10:00:00+02:00']);
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-2', row: ['caseRef' => 'case-x', 'documentRef' => 'doc-2', 'classification' => 'niet_openbaar', 'assessedBy' => 'bram']);
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-3', row: ['caseRef' => 'case-y', 'documentRef' => 'doc-3', 'classification' => 'openbaar']);
		$this->store->seed(schema: 'wooDocumentAssessment', uuid: 'a-4', row: ['caseRef' => 'case-y', 'classification' => 'openbaar']);
		$this->store->seed(schema: 'documentReview', uuid: 'r-3', row: ['case' => 'case-y', 'documentRef' => 'doc-3', 'relevance' => 'out-of-scope']);
	}//end setUp()

	/**
	 * The repair over the store.
	 *
	 * @param array<string, string> $config The configured keys.
	 *
	 * @return CreateDocumentReviews The step.
	 */
	private function step(array $config = ['register' => 'dossiq', 'woo_assessment_schema' => 'wooDocumentAssessment', 'document_review_schema' => 'documentReview']): CreateDocumentReviews {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => ($config[$key] ?? $default));

		return new CreateDocumentReviews(
			settingsService: $settings,
			reviews: new DocumentRelevance(settingsService: $settings, logger: $this->createMock(LoggerInterface::class)),
		);
	}//end step()

	/**
	 * Each assessed document without a review gets one in-scope review, marked by its assessor.
	 *
	 * @return void
	 */
	public function testEveryAssessedDocumentGetsOneInScopeReview(): void {
		$this->step()->run($this->createMock(IOutput::class));

		$byDocument = array_column($this->store->all('documentReview'), null, 'documentRef');
		$this->assertCount(3, $byDocument);
		$this->assertSame('in-scope', $byDocument['doc-1']['relevance']);
		$this->assertSame('reviewer', $byDocument['doc-1']['relevanceSource']);
		$this->assertSame('anna', $byDocument['doc-1']['markedBy']);
		$this->assertSame('2026-10-01T10:00:00+02:00', $byDocument['doc-1']['markedAt']);
		$this->assertSame('case-x', $byDocument['doc-2']['case']);
		$this->assertArrayNotHasKey('markedAt', $byDocument['doc-2']);
		// A review that exists keeps what it says.
		$this->assertSame('out-of-scope', $byDocument['doc-3']['relevance']);
	}//end testEveryAssessedDocumentGetsOneInScopeReview()

	/**
	 * A second run creates nothing.
	 *
	 * @return void
	 */
	public function testASecondRunCreatesNothing(): void {
		$this->step()->run($this->createMock(IOutput::class));
		$writes = $this->store->writes;

		$this->step()->run($this->createMock(IOutput::class));

		$this->assertSame($writes, $this->store->writes);
		$this->assertCount(3, $this->store->all('documentReview'));
	}//end testASecondRunCreatesNothing()

	/**
	 * A review the store refuses is counted as failed, and the run goes on to
	 * the next document instead of aborting the upgrade.
	 *
	 * @return void
	 */
	public function testARefusedReviewIsCountedFailedAndTheRunGoesOn(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key, string $default = ''): string => (['register' => 'dossiq', 'woo_assessment_schema' => 'wooDocumentAssessment'][$key] ?? $default));
		$reviews = $this->createMock(\OCA\Dossiq\Kernel\Contracts\DocumentRelevanceInterface::class);
		$reviews->method('isAvailable')->willReturn(true);
		$reviews->method('forCase')->willReturn([]);
		$reviews->expects($this->exactly(3))->method('save')->willThrowException(new \RuntimeException('store refused'));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Document reviews: 0 created, 3 failed.');

		(new CreateDocumentReviews(settingsService: $settings, reviews: $reviews))->run($output);
	}//end testARefusedReviewIsCountedFailedAndTheRunGoesOn()

	/**
	 * Without the review schema configured, the step skips and writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheReviewSchemaItSkips(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('skipped'));

		$this->step(config: ['register' => 'dossiq', 'woo_assessment_schema' => 'wooDocumentAssessment'])->run($output);

		$this->assertSame(0, $this->store->writes);
		$this->assertSame('Mark every assessed document as in scope', $this->step()->getName());
	}//end testWithoutTheReviewSchemaItSkips()
}//end class
