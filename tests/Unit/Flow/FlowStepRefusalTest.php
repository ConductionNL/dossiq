<?php

/**
 * A refused act fails the flow step with its sentence in the reader's
 * language, or with its rule code when it has no sentence.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Flow\FlowStepRefusal;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/automatic-actions-surface/spec.md
 */
class FlowStepRefusalTest extends TestCase {

	/**
	 * A translator that marks what it translated.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: ' . $text);
		return $l10n;
	}//end l10n()

	/**
	 * The refusal's sentence is translated and the refusal is kept as the cause.
	 *
	 * @return void
	 */
	public function testTheSentenceIsTranslatedAndTheRefusalIsTheCause(): void {
		$refused = new RefusedException(rule: 'case-on-hold', sentence: 'The case is on hold.');

		$failure = (new FlowStepRefusal(l10n: $this->l10n()))->failureOf(e: $refused);

		self::assertSame(expected: 'NL: The case is on hold.', actual: $failure->getMessage());
		self::assertSame(expected: $refused, actual: $failure->getPrevious());
	}//end testTheSentenceIsTranslatedAndTheRefusalIsTheCause()

	/**
	 * A refusal without a sentence fails the step with its rule code, untranslated.
	 *
	 * @return void
	 */
	public function testARefusalWithoutASentenceGivesItsCode(): void {
		$refused = new RefusedException(rule: 'case-on-hold', sentence: '');

		$failure = (new FlowStepRefusal(l10n: $this->l10n()))->failureOf(e: $refused);

		self::assertSame(expected: 'case_on_hold', actual: $failure->getMessage());
		self::assertSame(expected: $refused, actual: $failure->getPrevious());
	}//end testARefusalWithoutASentenceGivesItsCode()
}//end class
