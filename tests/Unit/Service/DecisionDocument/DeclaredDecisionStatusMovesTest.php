<?php

/**
 * Unit tests for DeclaredDecisionStatusMoves.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DeclaredDecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference;
use PHPUnit\Framework\TestCase;

/**
 * A decision kind given as data moves on the core like a kind with a class of its own.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\PackageDecisionKinds::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[CoversClass(DeclaredDecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\StoredDecisionStatus::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class DeclaredDecisionStatusMovesTest extends TestCase {

	/**
	 * The grant kind as a package declares it.
	 *
	 * @return DeclaredDecisionStatusMoves
	 */
	private function grantMoves(): DeclaredDecisionStatusMoves {
		return new DeclaredDecisionStatusMoves(
			lifecycle: BareDecisionDocumentLifecycle::make(),
			kind: 'subsidieBeschikking',
			block: [
				'authorityRequired' => false,
				'remedyRequired' => false,
				'signed' => false,
				'statusNames' => ['sent' => 'granted'],
				'statusAliases' => ['withdrawn' => 'archived'],
			],
			olderStatuses: ['draft', 'granted', 'withdrawn'],
		);
	}//end grantMoves()

	/**
	 * A draft moves to approved.
	 *
	 * @return void
	 */
	public function testADraftMovesToApproved(): void {
		$changes = $this->grantMoves()->move(move: new DeclaredKindMove(document: ['kind' => 'subsidieBeschikking', 'currentStatus' => 'draft'],
			to: 'approved',
			actor: 'marieke',
			moment: new DateTimeImmutable('2027-01-02T10:00:00+00:00')));

		$this->assertSame(expected: 'approved', actual: $changes['currentStatus']);
	}//end testADraftMovesToApproved()

	/**
	 * A withdrawn decision reads as archived and moves nowhere.
	 *
	 * @return void
	 */
	public function testAWithdrawnDecisionIsRefused(): void {
		$this->expectException(exception: RefusedException::class);

		$this->grantMoves()->move(move: new DeclaredKindMove(document: ['kind' => 'subsidieBeschikking', 'currentStatus' => 'withdrawn'],
			to: 'approved',
			actor: 'marieke',
			moment: new DateTimeImmutable('2027-01-02T10:00:00+00:00')));
	}//end testAWithdrawnDecisionIsRefused()

	/**
	 * The older field keeps the declared statuses and shows any other as draft.
	 *
	 * @return void
	 */
	public function testTheOlderFieldHoldsOnlyTheDeclaredStatuses(): void {
		$moves = $this->grantMoves();

		$this->assertSame(expected: 'granted', actual: $moves->withOlderStatus(patch: ['currentStatus' => 'granted'])['status']);
		$this->assertSame(expected: 'draft', actual: $moves->withOlderStatus(patch: ['currentStatus' => 'signed'])['status']);
		$this->assertSame(expected: 'signed', actual: $moves->storedStatusOf(decision: ['status' => 'draft', 'signedBy' => 'marieke']));
	}//end testTheOlderFieldHoldsOnlyTheDeclaredStatuses()
}//end class
