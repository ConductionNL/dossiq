<?php

/**
 * Unit tests for DecisionLetterChain: a case's beschikkingen in issue order,
 * each in force, replaced (with the number that replaced it) or a draft, its
 * number under the field of its kind, and a draft correction naming the
 * number it corrects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\DecisionLetterChain;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionLetterChain::class)]
class DecisionLetterChainTest extends TestCase {

	/**
	 * A case with a beschikking and two corrections, stored out of order, the
	 * last correction still a draft started from the second.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function storedChain(): array {
		return [
			[
				'id' => 'b3', 'reference' => 'B-2026-000125', 'decisionType' => 'amendment', 'currentStatus' => 'signed',
				'supersedes' => 'b2', 'supersededBy' => 'b4', 'announcementDate' => '2026-10-01',
				'@self' => ['id' => 'b3', 'created' => '2026-09-25T10:00:00+00:00'],
			],
			[
				'id' => 'b1', 'reference' => 'B-2026-000123', 'decisionType' => 'toekenning', 'currentStatus' => 'sent',
				'supersededBy' => 'b2', 'announcementDate' => '2026-08-12',
				'@self' => ['id' => 'b1', 'created' => '2026-08-10T09:00:00+00:00'],
			],
			[
				'id' => 'b4', 'reference' => 'B-2026-000126', 'decisionType' => 'withdrawal', 'currentStatus' => 'draft',
				'supersedes' => 'b3', 'supersededBy' => '',
				'@self' => ['id' => 'b4', 'created' => '2026-10-09T08:30:00+00:00'],
			],
			[
				'id' => 'b2', 'reference' => 'B-2026-000124', 'decisionType' => 'amendment', 'currentStatus' => 'archived',
				'supersedes' => 'b1', 'supersededBy' => 'b3',
				'signature' => ['signingMoment' => '2026-09-02T14:12:00+00:00'],
				'@self' => ['id' => 'b2', 'created' => '2026-08-30T11:00:00+00:00'],
			],
		];
	}//end storedChain()

	/**
	 * All of them are listed in issue order with their numbers.
	 *
	 * @return void
	 */
	public function testTheChainListsEveryBeschikkingInIssueOrder(): void {
		$chain = (new DecisionLetterChain())->rowsOf(rows: $this->storedChain());

		$this->assertSame(expected: ['b1', 'b2', 'b3', 'b4'], actual: array_column($chain, 'id'));
		$this->assertSame(expected: ['B-2026-000123', 'B-2026-000124', 'B-2026-000125', 'B-2026-000126'], actual: array_column($chain, 'reference'));
	}//end testTheChainListsEveryBeschikkingInIssueOrder()

	/**
	 * A replaced one names the number that replaced it; a draft is a draft.
	 *
	 * @return void
	 */
	public function testEachSaysWhetherItIsInForceOrWhichReplacedIt(): void {
		$chain = (new DecisionLetterChain())->rowsOf(rows: $this->storedChain());

		$this->assertSame(expected: ['replaced', 'replaced', 'replaced', 'draft'], actual: array_column($chain, 'state'));
		$this->assertSame(expected: ['B-2026-000124', 'B-2026-000125', 'B-2026-000126', ''], actual: array_column($chain, 'replacedBy'));
	}//end testEachSaysWhetherItIsInForceOrWhichReplacedIt()

	/**
	 * A signed beschikking that names no successor is in force; one not signed
	 * yet (draft or only approved under mandate) is a draft.
	 *
	 * @return void
	 */
	public function testASignedBeschikkingWithoutASuccessorIsInForce(): void {
		$chain = (new DecisionLetterChain())->rowsOf(
			rows: [
				['id' => 'a', 'reference' => 'B-1', 'currentStatus' => 'signed', '@self' => ['created' => '2026-01-01']],
				['id' => 'b', 'reference' => 'B-2', 'currentStatus' => 'approved-mandate', '@self' => ['created' => '2026-01-02']],
				['id' => 'c', 'reference' => 'B-3', '@self' => ['created' => '2026-01-03']],
			]
		);

		$this->assertSame(expected: ['in-force', 'draft', 'draft'], actual: array_column($chain, 'state'));
	}//end testASignedBeschikkingWithoutASuccessorIsInForce()

	/**
	 * The number sits under the field of the beschikking's kind, so the page
	 * names the kind in its own words.
	 *
	 * @return void
	 */
	public function testTheNumberSitsUnderTheFieldOfItsKind(): void {
		$chain = (new DecisionLetterChain())->rowsOf(rows: $this->storedChain());

		$this->assertSame(expected: ['B-2026-000123', '', '', ''], actual: array_column($chain, 'decisionReference'));
		$this->assertSame(expected: ['', 'B-2026-000124', 'B-2026-000125', ''], actual: array_column($chain, 'amendmentReference'));
		$this->assertSame(expected: ['', '', '', 'B-2026-000126'], actual: array_column($chain, 'withdrawalReference'));
	}//end testTheNumberSitsUnderTheFieldOfItsKind()

	/**
	 * A signed one says when it was issued: the announcement date, else the
	 * day it was signed. A draft says what it corrects and when it was started.
	 *
	 * @return void
	 */
	public function testIssueDatesAndTheDraftCorrectionsOrigin(): void {
		$chain = (new DecisionLetterChain())->rowsOf(rows: $this->storedChain());

		$this->assertSame(expected: ['2026-08-12', '2026-09-02', '2026-10-01', ''], actual: array_column($chain, 'issuedOn'));
		$this->assertSame(expected: ['', '', '', 'B-2026-000125'], actual: array_column($chain, 'draftOf'));
		$this->assertSame(expected: ['', '', '', '2026-10-09'], actual: array_column($chain, 'draftStartedOn'));
		$this->assertArrayNotHasKey(key: 'startedOn', array: $chain[0]);
	}//end testIssueDatesAndTheDraftCorrectionsOrigin()

	/**
	 * A successor outside the case's list still marks the original replaced,
	 * without a number to name; a case without beschikkingen has no chain.
	 *
	 * @return void
	 */
	public function testAnUnknownSuccessorStillReplacesAndNoRowsIsNoChain(): void {
		$chain = (new DecisionLetterChain())->rowsOf(
			rows: [['@self' => ['id' => 'x', 'created' => '2026-01-01'], 'reference' => 'B-9', 'currentStatus' => 'signed', 'supersededBy' => 'elsewhere']]
		);

		$this->assertSame(expected: 'x', actual: $chain[0]['id']);
		$this->assertSame(expected: 'replaced', actual: $chain[0]['state']);
		$this->assertSame(expected: '', actual: $chain[0]['replacedBy']);
		$this->assertSame(expected: [], actual: (new DecisionLetterChain())->rowsOf(rows: []));
	}//end testAnUnknownSuccessorStillReplacesAndNoRowsIsNoChain()

	/**
	 * Corrections made within the same second still follow what they correct,
	 * whatever their numbers; a loop in the data does not hang the read.
	 *
	 * @return void
	 */
	public function testACorrectionMadeInTheSameSecondStillFollowsWhatItCorrects(): void {
		$second = '2026-11-29T18:40:44+00:00';
		$chain = (new DecisionLetterChain())->rowsOf(
			rows: [
				['id' => 'c', 'reference' => 'B-2026-000004', 'supersedes' => 'b', 'currentStatus' => 'signed', '@self' => ['created' => $second]],
				['id' => 'a', 'reference' => 'Z-1', 'supersededBy' => 'b', 'currentStatus' => 'signed', '@self' => ['created' => $second]],
				[
					'id' => 'b', 'reference' => 'B-2026-000003', 'supersedes' => 'a', 'supersededBy' => 'c', 'currentStatus' => 'signed',
					'@self' => ['created' => $second],
				],
			]
		);

		$this->assertSame(expected: ['a', 'b', 'c'], actual: array_column($chain, 'id'));
		$this->assertArrayNotHasKey(key: 'depth', array: $chain[0]);

		$loop = (new DecisionLetterChain())->rowsOf(
			rows: [
				['id' => 'x', 'reference' => 'B-1', 'supersedes' => 'y', '@self' => ['created' => $second]],
				['id' => 'y', 'reference' => 'B-2', 'supersedes' => 'x', '@self' => ['created' => $second]],
			]
		);
		$this->assertCount(expectedCount: 2, haystack: $loop);
	}//end testACorrectionMadeInTheSameSecondStillFollowsWhatItCorrects()
}//end class
