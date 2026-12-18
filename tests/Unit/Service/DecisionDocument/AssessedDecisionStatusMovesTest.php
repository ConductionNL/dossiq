<?php

/**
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
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\AssessedDecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The assessed decision asks the decision-document core before it is raised.
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
 */
class AssessedDecisionStatusMovesTest extends TestCase {

	/**
	 * A case without a decision approves it, stored as ready, with who approved it and when.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return void
	 */
	#[DataProvider('undecidedCases')]
	public function testAnUndecidedCaseIsApprovedAsReady(array $case): void {
		$moves   = new AssessedDecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());
		$changes = $moves->approve(case: $case, actor: 'marieke', now: new DateTimeImmutable('2026-12-12T10:00:00+00:00'));

		$this->assertSame('ready', $changes['currentStatus']);
		$this->assertSame('marieke', $changes['approvedBy']);
		$this->assertSame('2026-12-12T10:00:00+00:00', $changes['approvedAt']);
		$this->assertArrayNotHasKey('approvedAct', $changes, 'The decision app decides, so no mandate act is asked.');
	}//end testAnUndecidedCaseIsApprovedAsReady()

	/**
	 * Cases that hold no decision yet.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function undecidedCases(): array {
		return [
			'no publication state' => [['id' => 'c1']],
			'empty state' => [['id' => 'c1', 'wooPublicationStatus' => '  ']],
			'none' => [['id' => 'c1', 'wooPublicationStatus' => 'none']],
		];
	}//end undecidedCases()

	/**
	 * A case whose decision is assembled, published or withdrawn is refused with the core's sentence.
	 *
	 * @param string $stored The stored publication state.
	 * @param string $from   The generic status the core names.
	 *
	 * @return void
	 */
	#[DataProvider('decidedCases')]
	public function testADecidedCaseIsRefused(string $stored, string $from): void {
		$moves = new AssessedDecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());

		try {
			$moves->approve(case: ['id' => 'c1', 'wooPublicationStatus' => $stored], actor: 'marieke', now: new DateTimeImmutable());
			$this->fail('A decided case must be refused.');
		} catch (RefusedException $refused) {
			$this->assertSame('decision-document-transition', $refused->getRule());
			$this->assertSame(RefusedException::STATUS_REFUSED, $refused->getStatus());
			$this->assertSame(sprintf('A decision cannot move from %s to approved.', $from), $refused->getSentence());
		}
	}//end testADecidedCaseIsRefused()

	/**
	 * Stored states that hold a decision, with the generic status each reads as.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function decidedCases(): array {
		return [
			'ready' => ['ready', 'approved'],
			'published' => ['published', 'sent'],
			'withdrawn' => ['withdrawn', 'archived'],
		];
	}//end decidedCases()

	/**
	 * The stored status reads the case's publication state; a case without one holds a draft.
	 *
	 * @return void
	 */
	public function testTheStoredStatusReadsThePublicationState(): void {
		$this->assertSame('draft', AssessedDecisionStatusMoves::storedStatusOf(case: []));
		$this->assertSame('draft', AssessedDecisionStatusMoves::storedStatusOf(case: ['wooPublicationStatus' => '']));
		$this->assertSame('ready', AssessedDecisionStatusMoves::storedStatusOf(case: ['wooPublicationStatus' => ' ready ']));
	}//end testTheStoredStatusReadsThePublicationState()

	/**
	 * Approving now stamps the moment of the call.
	 *
	 * @return void
	 */
	public function testApprovingNowStampsTheMomentOfTheCall(): void {
		$moves  = new AssessedDecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());
		$before = new DateTimeImmutable('-1 second');

		$changes = $moves->approveNow(case: ['id' => 'c1'], actor: 'marieke');

		$approvedAt = new DateTimeImmutable($changes['approvedAt']);
		$this->assertSame('ready', $changes['currentStatus']);
		$this->assertSame('marieke', $changes['approvedBy']);
		$this->assertGreaterThanOrEqual($before, $approvedAt);
		$this->assertLessThanOrEqual(new DateTimeImmutable('+1 second'), $approvedAt);
	}//end testApprovingNowStampsTheMomentOfTheCall()
}//end class
