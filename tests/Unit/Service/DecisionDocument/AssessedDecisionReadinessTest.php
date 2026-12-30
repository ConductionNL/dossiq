<?php

/**
 * The guards before an assessed decision: every document assessed, and
 * something to decide on unless the case records that its search found nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-is-decided-from-its-assessments-in-one-dialog-req-das-003
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Service\DecisionDocument\AssessedDecisionReadiness;
use OCA\Dossiq\Service\DecisionDocument\LocalDecisionRecord;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\AssessedDecisionReadiness::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\LocalDecisionRecord::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionRecordComposer::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PublicationReadiness::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseReadAndPatch::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Assessment\DocumentSearchOutcome::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\CaseDecisionLink::class)]
class AssessedDecisionReadinessTest extends TestCase {

	/**
	 * The register the case is read from.
	 *
	 * @var InMemoryRegister
	 */
	private InMemoryRegister $register;

	/**
	 * The document assessments of the case.
	 *
	 * @var DocumentAssessments&MockObject
	 */
	private DocumentAssessments $assessments;

	/**
	 * Seed an empty register and a stub for the assessments.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->register    = new InMemoryRegister();
		$this->assessments = $this->createMock(DocumentAssessments::class);
	}//end setUp()

	/**
	 * The readiness guard over the register and the assessments.
	 *
	 * @param bool $withObjectService Whether OpenRegister is there to read the case from.
	 *
	 * @return AssessedDecisionReadiness
	 */
	private function readiness(bool $withObjectService = true): AssessedDecisionReadiness {
		/** @var SettingsService&MockObject $settings */
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($withObjectService === true ? $this->register : null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? $default
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new AssessedDecisionReadiness(
			assessmentService: $this->assessments,
			localRecord: new LocalDecisionRecord(settingsService: $settings, logger: $logger),
		);
	}//end readiness()

	/**
	 * A document still waiting for its assessment refuses the decision, naming the count and the documents,
	 * before anything else is asked.
	 *
	 * @return void
	 */
	public function testAnOutstandingDocumentRefusesTheDecision(): void {
		$this->assessments->method('getOutstanding')->with(caseId: 'case-1')
			->willReturn(['count' => 2, 'documents' => ['doc-a', 'doc-b']]);
		$this->assessments->expects($this->never())->method('getDocumentsUnderReview');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'Cannot create besluit: 2 document(s) still need assessment. Document IDs: doc-a, doc-b'
		);

		$this->readiness()->assertDecidable(caseId: 'case-1');
	}//end testAnOutstandingDocumentRefusesTheDecision()

	/**
	 * A case with every document under review assessed is decidable, without reading the case's search record.
	 *
	 * @return void
	 */
	public function testAssessedDocumentsUnderReviewMakeTheCaseDecidable(): void {
		$this->assessments->method('getOutstanding')->willReturn(['count' => 0, 'documents' => []]);
		$this->assessments->expects($this->once())->method('getDocumentsUnderReview')->with(caseId: 'case-1')
			->willReturn([['id' => 'doc-a']]);

		// No case row is seeded and OpenRegister is absent: reaching the search record would refuse.
		$this->readiness(withObjectService: false)->assertDecidable(caseId: 'case-1');

		self::assertSame([], $this->register->unscopedReads);
	}//end testAssessedDocumentsUnderReviewMakeTheCaseDecidable()

	/**
	 * A case without documents is decidable when it records, with a note, that its search found nothing.
	 *
	 * @return void
	 */
	public function testACaseThatRecordsNothingFoundIsDecidable(): void {
		$this->assessments->method('getOutstanding')->willReturn(['count' => 0, 'documents' => []]);
		$this->assessments->method('getDocumentsUnderReview')->willReturn([]);
		$this->register->seed(
			schema: 'case',
			uuid: 'case-1',
			row: ['documentSearchOutcome' => 'nothing_found', 'documentSearchNote' => 'Archive searched, nothing held.']
		);

		$this->readiness()->assertDecidable(caseId: 'case-1');

		$this->addToAssertionCount(1);
	}//end testACaseThatRecordsNothingFoundIsDecidable()

	/**
	 * "Nothing found" without a note, and a case that cannot be read, leave nothing to decide on.
	 *
	 * @return array<string, array{0: bool, 1: array<string, mixed>|null}>
	 */
	public static function nothingToDecideOn(): array {
		return [
			'nothing found without a note' => [true, ['documentSearchOutcome' => 'nothing_found', 'documentSearchNote' => '  ']],
			'no search outcome recorded'   => [true, ['title' => 'A case']],
			'case not in the register'     => [true, null],
			'OpenRegister unavailable'     => [false, ['documentSearchOutcome' => 'nothing_found', 'documentSearchNote' => 'note']],
		];
	}//end nothingToDecideOn()

	/**
	 * A case without documents that does not record "nothing found" is refused.
	 *
	 * @param bool                      $withObjectService Whether OpenRegister is there.
	 * @param array<string, mixed>|null $case              The stored case, or null for none.
	 *
	 * @return void
	 */
	#[DataProvider('nothingToDecideOn')]
	public function testACaseWithNothingToDecideOnIsRefused(bool $withObjectService, ?array $case): void {
		$this->assessments->method('getOutstanding')->willReturn(['count' => 0, 'documents' => []]);
		$this->assessments->method('getDocumentsUnderReview')->willReturn([]);
		if ($case !== null) {
			$this->register->seed(schema: 'case', uuid: 'case-1', row: $case);
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'This case has no documents yet. Gather documents first, or record in the search plan that nothing was found.'
		);

		$this->readiness(withObjectService: $withObjectService)->assertDecidable(caseId: 'case-1');
	}//end testACaseWithNothingToDecideOnIsRefused()
}//end class
