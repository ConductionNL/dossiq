<?php

/**
 * ScoringSheet criteria and refusal tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Scoring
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
 * @spec openspec/specs/dossiq-procurement-tender-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Scoring;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Service\Scoring\CriterionScorer;
use OCA\Dossiq\Service\Scoring\FormulaScorer;
use OCA\Dossiq\Service\Scoring\ScoringRecords;
use OCA\Dossiq\Service\Scoring\ScoringSheet;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Criteria replace the formula on the sheet and in scoring; a failing formula or an unreachable register refuses.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Scoring\ScoringSheet::class)]
#[UsesClass(\OCA\Dossiq\Service\Scoring\ScoringValue::class)]
class ScoringSheetCoverageTest extends TestCase {

	/**
	 * The scoring records.
	 *
	 * @var ScoringRecords&MockObject
	 */
	private ScoringRecords $records;

	/**
	 * The criterion scorer.
	 *
	 * @var CriterionScorer&MockObject
	 */
	private CriterionScorer $criteria;

	/**
	 * The formula scorer.
	 *
	 * @var FormulaScorer&MockObject
	 */
	private FormulaScorer $scorer;

	/**
	 * A sheet over case case-1 naming formula f-1, with one admissible bid b-1.
	 *
	 * @param object|null $objectService The object service.
	 *
	 * @return ScoringSheet The sheet.
	 */
	private function sheet(?object $objectService = null): ScoringSheet {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$this->records = $this->createMock(originalClassName: ScoringRecords::class);
		$this->records->method('scorableSubmissions')->willReturn([['id' => 'b-1', 'name' => 'Bouwbedrijf', 'state' => 'admissible']]);
		$this->records->method('formulaRecord')->willReturn(['title' => 'Kwaliteit', 'variables' => ['q']]);
		$this->records->method('evaluationsBy')->willReturn([]);
		$cases = $this->createMock(originalClassName: CaseObjectReaderInterface::class);
		$cases->method('fetchCaseById')->willReturn(['id' => 'case-1', 'scoringFormula' => 'f-1']);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$this->criteria = $this->createMock(originalClassName: CriterionScorer::class);
		$this->scorer   = $this->createMock(originalClassName: FormulaScorer::class);

		return new ScoringSheet(settings: $settings, records: $this->records, cases: $cases, l10n: $l10n, scorer: $this->scorer, criteria: $this->criteria);
	}//end sheet()

	/**
	 * A case with criteria shows them as the inputs, with their labels.
	 *
	 * @return void
	 */
	public function testTheSheetOfACaseWithCriteriaShowsTheCriteria(): void {
		$sheet = $this->sheet();
		$this->records->method('criteriaOf')->willReturn([['id' => 'c-1']]);
		$this->criteria->method('inputs')->willReturn(['quality' => 'Kwaliteit']);

		$read = $sheet->forCase(caseId: 'case-1', userId: 'jan');

		self::assertSame(expected: ['quality'], actual: $read['inputs']);
		self::assertSame(expected: ['quality' => 'Kwaliteit'], actual: $read['inputLabels']);
		self::assertSame(expected: ['key' => 'f-1', 'title' => 'Kwaliteit'], actual: $read['formula']);
	}//end testTheSheetOfACaseWithCriteriaShowsTheCriteria()

	/**
	 * Scoring a case with criteria answers the criterion scorer's refusal.
	 *
	 * @return void
	 */
	public function testScoringByCriteriaAnswersItsRefusal(): void {
		$sheet = $this->sheet();
		$this->records->method('criteriaOf')->willReturn([['id' => 'c-1']]);
		$this->criteria->expects($this->once())->method('score')->with([['id' => 'c-1']], ['quality' => 'x'])
			->willReturn(['refusal' => 'Enter a score for Kwaliteit.']);
		$this->scorer->expects($this->never())->method('score');

		self::assertSame(
			expected: ['refusal' => 'Enter a score for Kwaliteit.'],
			actual: $sheet->score(caseId: 'case-1', submissionId: 'b-1', scores: ['quality' => 'x'], userId: 'jan')
		);
	}//end testScoringByCriteriaAnswersItsRefusal()

	/**
	 * A formula that cannot be applied refuses with the reason.
	 *
	 * @return void
	 */
	public function testAFormulaThatCannotBeAppliedRefuses(): void {
		$sheet = $this->sheet();
		$this->records->method('criteriaOf')->willReturn([]);
		$this->scorer->method('score')->willThrowException(new InvalidArgumentException('division by zero'));

		self::assertSame(
			expected: ['refusal' => 'The scoring formula could not be applied: division by zero'],
			actual: $sheet->score(caseId: 'case-1', submissionId: 'b-1', scores: ['q' => '5'], userId: 'jan')
		);
	}//end testAFormulaThatCannotBeAppliedRefuses()

	/**
	 * A score that cannot be stored because the register is gone refuses.
	 *
	 * @return void
	 */
	public function testAnUnreachableRegisterRefusesTheScore(): void {
		$sheet = $this->sheet(objectService: null);
		$this->records->method('criteriaOf')->willReturn([]);
		$this->scorer->method('score')->willReturn(7.5);

		self::assertSame(
			expected: ['refusal' => 'The register cannot be reached. Try again later.'],
			actual: $sheet->score(caseId: 'case-1', submissionId: 'b-1', scores: ['q' => '5'], userId: 'jan')
		);
	}//end testAnUnreachableRegisterRefusesTheScore()
}//end class
