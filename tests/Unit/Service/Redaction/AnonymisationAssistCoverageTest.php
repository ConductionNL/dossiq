<?php

/**
 * AnonymisationAssist span-preview and availability tests.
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
 * @spec openspec/specs/document-redaction/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Redaction;

use OCA\Dossiq\Service\Ai\AiAuditService;
use OCA\Dossiq\Service\AiService;
use OCA\Dossiq\Service\Assistant\HermiqAnonymisationClient;
use OCA\Dossiq\Service\Redaction\AnonymisationAssist;
use OCA\Dossiq\Review\DocumentAssessments;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Redaction\AnonymisationAssist::class)]
#[UsesClass(\OCA\Dossiq\Service\Redaction\RulesFloorProposal::class)]
class AnonymisationAssistCoverageTest extends TestCase {

	/**
	 * Rules floor.
	 *
	 * @var AiService&MockObject
	 */
	private AiService&MockObject $aiService;

	/**
	 * Hermiq client.
	 *
	 * @var HermiqAnonymisationClient&MockObject
	 */
	private HermiqAnonymisationClient&MockObject $hermiq;

	/**
	 * Service under test.
	 *
	 * @var AnonymisationAssist
	 */
	private AnonymisationAssist $service;

	/**
	 * Builds the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->aiService = $this->createMock(originalClassName: AiService::class);
		$this->hermiq    = $this->createMock(originalClassName: HermiqAnonymisationClient::class);
		$this->service   = new AnonymisationAssist(
			aiService: $this->aiService,
			auditService: $this->createMock(originalClassName: AiAuditService::class),
			hermiqClient: $this->hermiq,
			assessmentService: $this->createMock(originalClassName: DocumentAssessments::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Availability is the Hermiq client's.
	 *
	 * @return void
	 */
	public function testLlmAssistAvailabilityIsHermiqs(): void {
		$this->hermiq->expects($this->exactly(count: 2))->method('isAvailable')->willReturnOnConsecutiveCalls(true, false);

		$this->assertTrue(condition: $this->service->isLlmAssistAvailable());
		$this->assertFalse(condition: $this->service->isLlmAssistAvailable());
	}//end testLlmAssistAvailabilityIsHermiqs()

	/**
	 * Blank text scans nothing and reports availability.
	 *
	 * @return void
	 */
	public function testBlankTextScansNothing(): void {
		$this->hermiq->method('isAvailable')->willReturn(true);
		$this->aiService->expects($this->never())->method('detectDeterministicPiiSpans');
		$this->hermiq->expects($this->never())->method('detectPii');

		$this->assertSame(
			expected: ['spans' => [], 'source' => 'rules_only', 'llmAvailable' => true],
			actual: $this->service->spansFor(text: "  \n ", documentRef: 'doc-1')
		);
	}//end testBlankTextScansNothing()

	/**
	 * Without Hermiq the rule spans answer, tagged, over the text cut at the length cap.
	 *
	 * @return void
	 */
	public function testRulesOnlyOverTheCappedText(): void {
		$this->hermiq->method('isAvailable')->willReturn(false);
		$this->aiService->expects($this->once())->method('detectDeterministicPiiSpans')
			->with(str_repeat('a', 12000))
			->willReturn([['start' => 0, 'end' => 3, 'category' => 'bsn']]);

		$answer = $this->service->spansFor(text: str_repeat('a', 12005), documentRef: 'doc-1');

		$this->assertSame(
			expected: ['spans' => [['start' => 0, 'end' => 3, 'category' => 'bsn', 'source' => 'rule']], 'source' => 'rules_only', 'llmAvailable' => false],
			actual: $answer
		);
	}//end testRulesOnlyOverTheCappedText()

	/**
	 * With Hermiq the text is sent with the document as audit context.
	 *
	 * @return void
	 */
	public function testHermiqIsAskedWithTheDocumentContext(): void {
		$this->hermiq->method('isAvailable')->willReturn(true);
		$this->aiService->method('detectDeterministicPiiSpans')->willReturn([]);
		$this->hermiq->expects($this->once())->method('detectPii')
			->with('Jan woont hier', ['app' => 'dossiq', 'objectType' => 'document', 'objectRef' => 'doc-7'])
			->willReturn(['spans' => [], 'usage' => []]);

		$answer = $this->service->spansFor(text: 'Jan woont hier', documentRef: 'doc-7');

		$this->assertSame(expected: 'rules_plus_llm', actual: $answer['source']);
		$this->assertTrue(condition: $answer['llmAvailable']);
	}//end testHermiqIsAskedWithTheDocumentContext()
}//end class
