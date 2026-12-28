<?php

/**
 * CaseRemedy remedy-term completion coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\CaseTermsService;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\RemedyClauseDeclaration;
use OCA\Dossiq\Service\Term\RunningTermCompletion;
use OCA\Dossiq\Service\TermKind;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An objection in time completes the decision's remedy term.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\CaseRemedy::class)]
class CaseRemedyCoverageTest extends TestCase {

	/**
	 * The remedy with the given term completion.
	 *
	 * @param RunningTermCompletion|null $completion The completion.
	 *
	 * @return CaseRemedy
	 */
	private function remedy(?RunningTermCompletion $completion): CaseRemedy {
		return new CaseRemedy(
			store: $this->createMock(originalClassName: CaseStatusStore::class),
			caseTypes: $this->createMock(originalClassName: CaseTypeResolver::class),
			declaration: $this->createMock(originalClassName: RemedyClauseDeclaration::class),
			terms: $this->createMock(originalClassName: CaseTermsService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			completion: $completion
		);
	}//end remedy()

	/**
	 * The remedy term of the decision is completed with the objection as rationale.
	 *
	 * @return void
	 */
	public function testCompletesTheDecisionsRemedyTerm(): void {
		$completion = $this->createMock(originalClassName: RunningTermCompletion::class);
		$completion->expects($this->once())->method('complete')->with(
			'case-1',
			TermKind::REMEDY,
			'decision-7',
			'An objection was lodged within the term.'
		)->willReturn(1);

		$this->assertSame(expected: 1, actual: $this->remedy(completion: $completion)->completeTerm(caseId: 'case-1', decisionId: 'decision-7'));
	}//end testCompletesTheDecisionsRemedyTerm()

	/**
	 * Without a term store nothing is completed.
	 *
	 * @return void
	 */
	public function testWithoutCompletionNothingIsCompleted(): void {
		$this->assertSame(expected: 0, actual: $this->remedy(completion: null)->completeTerm(caseId: 'case-1', decisionId: 'decision-7'));
	}//end testWithoutCompletionNothingIsCompleted()
}//end class
