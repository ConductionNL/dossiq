<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\TransitionAsk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * How an ask says the move went through the assistant.
 *
 * @spec openspec/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\TransitionAsk::class)]
class TransitionAskTest extends TestCase {

	/**
	 * An ask is made by hand until it is given a via, and giving one leaves the original as it was.
	 *
	 * @return void
	 */
	public function testAViaIsGivenToACopy(): void {
		$byHand = new TransitionAsk(caseId: 'case-1', transitionId: 't1', userId: 'jan', resultTypeId: 'rt-1');

		$through = $byHand->withVia(via: 'assistant');

		self::assertSame(expected: '', actual: $byHand->via());
		self::assertSame(expected: 'assistant', actual: $through->via());
		self::assertSame(
			expected: ['case-1', 't1', 'jan', 'rt-1'],
			actual: [$through->caseId, $through->transitionId, $through->userId, $through->resultTypeId]
		);
	}//end testAViaIsGivenToACopy()

	/**
	 * present() hands back what a lookup found, and answers nothing found with the engine's error code.
	 */
	public function testPresentAnswersTheFoundOrTheErrorCode(): void {
		$ask = new TransitionAsk(caseId: 'case-1', transitionId: 't1', userId: 'jan', resultTypeId: null);

		$this->assertSame(['id' => 'case-1'], $ask->present(found: ['id' => 'case-1'], error: 'case_not_found'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('transition_not_found');
		$ask->present(found: null, error: 'transition_not_found');
	}
}//end class
