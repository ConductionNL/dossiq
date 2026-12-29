<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Objection
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Objection;

use DateTimeImmutable;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Objection\DecisionStatusMoves;
use OCA\Dossiq\Tests\Unit\Support\BareDecisionDocumentLifecycle;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The status a bezwaar decision is in, and a refused move as the caller's RuntimeException.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Objection\DecisionStatusMoves::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class DecisionStatusMovesTest extends TestCase {

	/**
	 * The moves over the real core with nothing bound.
	 *
	 * @return DecisionStatusMoves
	 */
	private static function moves(): DecisionStatusMoves {
		return new DecisionStatusMoves(lifecycle: BareDecisionDocumentLifecycle::make());
	}//end moves()

	/**
	 * The current status wins, then the older status field, and a decision carrying neither is a draft.
	 *
	 * @return void
	 */
	public function testTheStoredStatusFallsBackToDraft(): void {
		$moves = self::moves();

		$this->assertSame('draft', $moves->storedStatusOf(decision: []));
		$this->assertSame('draft', $moves->storedStatusOf(decision: ['currentStatus' => '  ', 'status' => '']));
		$this->assertSame('published', $moves->storedStatusOf(decision: ['currentStatus' => '', 'status' => ' published ']));
		$this->assertSame('awaiting-decidesk', $moves->storedStatusOf(decision: ['currentStatus' => 'awaiting-decidesk', 'status' => 'draft']));
	}//end testTheStoredStatusFallsBackToDraft()

	/**
	 * A move the core refuses reaches the caller as a RuntimeException carrying the core's sentence.
	 *
	 * @return void
	 */
	public function testARefusedMoveCarriesTheCoresSentence(): void {
		try {
			self::moves()->move(document: ['id' => 'dec-1'], to: 'no-such-status', actor: 'jan', now: new DateTimeImmutable('2026-12-01'));
			$this->fail('A move to no status was accepted.');
		} catch (RuntimeException $e) {
			$this->assertInstanceOf(RefusedException::class, $e->getPrevious());
			$this->assertNotInstanceOf(RefusedException::class, $e);
			$this->assertSame($e->getPrevious()->getSentence(), $e->getMessage());
			$this->assertNotSame('', $e->getMessage());
		}
	}//end testARefusedMoveCarriesTheCoresSentence()
}//end class
