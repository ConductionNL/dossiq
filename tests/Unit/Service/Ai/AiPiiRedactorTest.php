<?php

/**
 * Unit tests for AiPiiRedactor: BSNs, IBANs, Dutch phone numbers and postcodes
 * are found with their character offsets in text order, and stripped from a prompt
 * as a typed placeholder.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Ai;

use OCA\Dossiq\Service\Ai\AiPiiRedactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Ai\AiPiiRedactor::class)]
class AiPiiRedactorTest extends TestCase {

	private const TEXT = 'Bel 0612345678 over 1234 AB, BSN 123456782, rekening NL91ABNA0417164300.';

	public function testSpansAreFoundWithOffsetsInTextOrder(): void {
		$this->assertSame(
			[
				['start' => 4, 'end' => 14, 'category' => 'phone', 'text' => '0612345678'],
				['start' => 20, 'end' => 27, 'category' => 'postcode', 'text' => '1234 AB'],
				['start' => 33, 'end' => 42, 'category' => 'bsn', 'text' => '123456782'],
				['start' => 53, 'end' => 71, 'category' => 'iban', 'text' => 'NL91ABNA0417164300'],
			],
			(new AiPiiRedactor())->detectSpans(self::TEXT)
		);
	}//end testSpansAreFoundWithOffsetsInTextOrder()

	/**
	 * A span after an accented word counts characters, not bytes (dossiq#1295).
	 *
	 * @return void
	 */
	public function testOffsetsAreCharactersAfterMultibyteText(): void {
		$text  = 'Café 1234AB';
		$spans = (new AiPiiRedactor())->detectSpans(text: $text);

		$this->assertSame(expected: [['start' => 5, 'end' => 11, 'category' => 'postcode', 'text' => '1234AB']], actual: $spans);
		$this->assertSame(expected: '1234AB', actual: mb_substr($text, 5, 6));
	}//end testOffsetsAreCharactersAfterMultibyteText()

	/**
	 * Several multibyte names before a match still give character offsets that read the match back.
	 *
	 * @return void
	 */
	public function testOffsetsCountCharactersAcrossSeveralMultibyteNames(): void {
		$text  = 'Zoë Müller-Çelik, tel 0612345678';
		$spans = (new AiPiiRedactor())->detectSpans(text: $text);

		$this->assertSame(expected: 22, actual: $spans[0]['start']);
		$this->assertSame(expected: '0612345678', actual: mb_substr($text, $spans[0]['start'], ($spans[0]['end'] - $spans[0]['start'])));
	}//end testOffsetsCountCharactersAcrossSeveralMultibyteNames()

	public function testLongerDigitRunsAndLowercasePostcodesAreNothing(): void {
		$this->assertSame([], (new AiPiiRedactor())->detectSpans('Zaaknummer 12345678901234 en 1234 ab'));
	}//end testLongerDigitRunsAndLowercasePostcodesAreNothing()

	public function testAPromptIsStrippedToTypedPlaceholders(): void {
		$this->assertSame(
			'Bel [PHONE_REMOVED] over [POSTCODE_REMOVED], BSN [BSN_REMOVED], rekening [IBAN_REMOVED].',
			(new AiPiiRedactor())->strip(self::TEXT)
		);
		$this->assertSame('Geen persoonsgegevens.', (new AiPiiRedactor())->strip('Geen persoonsgegevens.'));
	}//end testAPromptIsStrippedToTypedPlaceholders()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A pattern that fails to run reports no span for its category and the others still do.
	 *
	 * @return void
	 */
	public function testAFailingPatternIsSkipped(): void {
		FunctionShadow::override('preg_match_all', static function (string $pattern, string $subject, &$matches, int $flags): int|false {
			if ($pattern === '/\b\d{9}\b/') {
				return false;
			}

			return \preg_match_all($pattern, $subject, $matches, $flags);
		});

		$spans = (new AiPiiRedactor())->detectSpans('BSN 123456789 woont op 1234 AB');

		self::assertSame([['start' => 23, 'end' => 30, 'category' => 'postcode', 'text' => '1234 AB']], $spans);
	}//end testAFailingPatternIsSkipped()

	/**
	 * A pattern that fails to replace throws instead of handing on the unredacted prompt.
	 *
	 * @return void
	 */
	public function testAFailingReplaceRefusesThePrompt(): void {
		FunctionShadow::override('preg_replace', static fn (): ?string => null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The prompt could not be redacted.');

		(new AiPiiRedactor())->strip('BSN 123456789');
	}//end testAFailingReplaceRefusesThePrompt()
}//end class
