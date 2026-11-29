<?php

/**
 * Unit tests for BeschikkingChain: a case's beschikkingen in issue order,
 * each in force, replaced (with the number that replaced it) or a draft, its
 * number under the field of its kind, and a draft correction naming the
 * number it corrects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Service\Beschikking\BeschikkingChain;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Beschikking\BeschikkingChain
 */
class BeschikkingChainTest extends TestCase {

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
		$chain = (new BeschikkingChain())->rowsOf(rows: $this->storedChain());

		self::assertSame(['b1', 'b2', 'b3', 'b4'], array_column($chain, 'id'));
		self::assertSame(
			['B-2026-000123', 'B-2026-000124', 'B-2026-000125', 'B-2026-000126'],
			array_column($chain, 'reference')
		);
	}//end testTheChainListsEveryBeschikkingInIssueOrder()

	/**
	 * A replaced one names the number that replaced it; a draft is a draft.
	 *
	 * @return void
	 */
	public function testEachSaysWhetherItIsInForceOrWhichReplacedIt(): void {
		$chain = (new BeschikkingChain())->rowsOf(rows: $this->storedChain());

		self::assertSame(['replaced', 'replaced', 'replaced', 'draft'], array_column($chain, 'state'));
		self::assertSame(['B-2026-000124', 'B-2026-000125', 'B-2026-000126', ''], array_column($chain, 'replacedBy'));
	}//end testEachSaysWhetherItIsInForceOrWhichReplacedIt()

	/**
	 * A signed beschikking that names no successor is in force; one not signed
	 * yet (draft or only approved under mandate) is a draft.
	 *
	 * @return void
	 */
	public function testASignedBeschikkingWithoutASuccessorIsInForce(): void {
		$chain = (new BeschikkingChain())->rowsOf(
			rows: [
				['id' => 'a', 'reference' => 'B-1', 'currentStatus' => 'signed', '@self' => ['created' => '2026-01-01']],
				['id' => 'b', 'reference' => 'B-2', 'currentStatus' => 'approved-mandate', '@self' => ['created' => '2026-01-02']],
				['id' => 'c', 'reference' => 'B-3', '@self' => ['created' => '2026-01-03']],
			]
		);

		self::assertSame(['in-force', 'draft', 'draft'], array_column($chain, 'state'));
	}//end testASignedBeschikkingWithoutASuccessorIsInForce()

	/**
	 * The number sits under the field of the beschikking's kind, so the page
	 * names the kind in its own words.
	 *
	 * @return void
	 */
	public function testTheNumberSitsUnderTheFieldOfItsKind(): void {
		$chain = (new BeschikkingChain())->rowsOf(rows: $this->storedChain());

		self::assertSame(['B-2026-000123', '', '', ''], array_column($chain, 'decisionReference'));
		self::assertSame(['', 'B-2026-000124', 'B-2026-000125', ''], array_column($chain, 'amendmentReference'));
		self::assertSame(['', '', '', 'B-2026-000126'], array_column($chain, 'withdrawalReference'));
	}//end testTheNumberSitsUnderTheFieldOfItsKind()

	/**
	 * A signed one says when it was issued: the announcement date, else the
	 * day it was signed. A draft says what it corrects and when it was started.
	 *
	 * @return void
	 */
	public function testIssueDatesAndTheDraftCorrectionsOrigin(): void {
		$chain = (new BeschikkingChain())->rowsOf(rows: $this->storedChain());

		self::assertSame(['2026-08-12', '2026-09-02', '2026-10-01', ''], array_column($chain, 'issuedOn'));
		self::assertSame(['', '', '', 'B-2026-000125'], array_column($chain, 'draftOf'));
		self::assertSame(['', '', '', '2026-10-09'], array_column($chain, 'draftStartedOn'));
		self::assertArrayNotHasKey('startedOn', $chain[0]);
	}//end testIssueDatesAndTheDraftCorrectionsOrigin()

	/**
	 * A successor outside the case's list still marks the original replaced,
	 * without a number to name; a case without beschikkingen has no chain.
	 *
	 * @return void
	 */
	public function testAnUnknownSuccessorStillReplacesAndNoRowsIsNoChain(): void {
		$chain = (new BeschikkingChain())->rowsOf(
			rows: [['@self' => ['id' => 'x', 'created' => '2026-01-01'], 'reference' => 'B-9', 'currentStatus' => 'signed', 'supersededBy' => 'elsewhere']]
		);

		self::assertSame('x', $chain[0]['id']);
		self::assertSame('replaced', $chain[0]['state']);
		self::assertSame('', $chain[0]['replacedBy']);
		self::assertSame([], (new BeschikkingChain())->rowsOf(rows: []));
	}//end testAnUnknownSuccessorStillReplacesAndNoRowsIsNoChain()
}//end class
