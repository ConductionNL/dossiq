<?php

/**
 * Answers Decision Refusals Test
 *
 * Every refusal code a decision document's service raises answers with its own
 * HTTP status and sentence, an unknown code answers 500 with a generic one, and
 * a refused transition names the states it may move to.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\AnswersDecisionRefusals;
use OCA\Dossiq\Exception\InvalidTransitionException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversTrait(\OCA\Dossiq\Controller\Support\AnswersDecisionRefusals::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
class AnswersDecisionRefusalsTest extends TestCase {

	/**
	 * A class that uses the trait and opens its private methods.
	 *
	 * @return object
	 */
	private function answers(): object {
		return new class {
			use AnswersDecisionRefusals {
				refusalMessage as public;
				runtimeStatus as public;
				runtimeMessage as public;
			}
		};
	}//end answers()

	/**
	 * Every refusal code with the status and the sentence it answers with.
	 *
	 * @return array<string, array{string, int, string}>
	 */
	public static function refusals(): array {
		return [
			'not found'          => ['not_found', Http::STATUS_NOT_FOUND, 'Beschikking not found'],
			'mandate'            => ['mandaat_insufficient', Http::STATUS_FORBIDDEN, 'Insufficient mandaat for this decision'],
			'immutable'          => ['immutable', Http::STATUS_CONFLICT, 'Beschikking is immutable in its current status'],
			'transition'         => ['invalid_transition', Http::STATUS_CONFLICT, 'Transition not allowed from the current status'],
			'signing open'       => ['signing_in_progress', Http::STATUS_CONFLICT, 'A signing request for this beschikking is open; wait until filinq concludes it'],
			'no case'            => ['zaakId_required', Http::STATUS_BAD_REQUEST, 'zaakId is required'],
			'signing away'       => ['signing_unavailable', Http::STATUS_SERVICE_UNAVAILABLE, 'Signing is not available: filinq must be installed, and its signing provider must offer the configured signature level'],
			'anything else'      => ['database down', Http::STATUS_INTERNAL_SERVER_ERROR, 'Could not complete the request'],
		];
	}//end refusals()

	/**
	 * Each code answers with its own status and sentence.
	 *
	 * @param string $code    The refusal code.
	 * @param int    $status  The status it answers with.
	 * @param string $message The sentence it answers with.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testACodeAnswersWithItsStatusAndSentence(string $code, int $status, string $message): void {
		$answers = $this->answers();

		self::assertSame($status, $answers->runtimeStatus(code: $code));
		self::assertSame($message, $answers->runtimeMessage(code: $code));
		self::assertSame($message, $answers->refusalMessage(refusal: new RuntimeException($code)));
	}//end testACodeAnswersWithItsStatusAndSentence()

	/**
	 * A refused transition names the states it may move to, or says there are none.
	 *
	 * @return void
	 */
	public function testARefusedTransitionNamesTheAllowedNextStates(): void {
		$answers = $this->answers();

		self::assertSame(
			'Transition not allowed from the current status. Allowed next states: vastgesteld, ingetrokken.',
			$answers->refusalMessage(refusal: new InvalidTransitionException(allowedNext: ['vastgesteld', 'ingetrokken']))
		);
		self::assertSame(
			'Transition not allowed from the current status. No next state is allowed now.',
			$answers->refusalMessage(refusal: new InvalidTransitionException())
		);
	}//end testARefusedTransitionNamesTheAllowedNextStates()
}//end class
