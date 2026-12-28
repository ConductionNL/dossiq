<?php

/**
 * BillingWords fallback coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Tenant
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
 * @spec openspec/specs/tenant-quotas/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Tenant;

use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The language fallback for numbers, and a month that is not a month.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Tenant\BillingWords::class)]
class BillingWordsCoverageTest extends TestCase {

	/**
	 * Words for a reader with the given language and locale.
	 *
	 * @param string $language The language code.
	 * @param string $locale   The locale code.
	 *
	 * @return BillingWords
	 */
	private function words(string $language, string $locale): BillingWords {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('getLocaleCode')->willReturn($locale);

		return new BillingWords(l10n: $l10n);
	}//end words()

	/**
	 * Without a locale, numbers are written in the reader's language.
	 *
	 * @return void
	 */
	public function testNumbersFallBackToTheLanguage(): void {
		$this->assertSame(expected: '1.234.567', actual: $this->words(language: 'nl', locale: '')->number(count: 1234567));
		$this->assertSame(expected: '1,234,567', actual: $this->words(language: 'nl', locale: 'en_US')->number(count: 1234567));
	}//end testNumbersFallBackToTheLanguage()

	/**
	 * A month that cannot be read is answered as given.
	 *
	 * @return void
	 */
	public function testUnreadableMonthIsAnsweredAsGiven(): void {
		$words = $this->words(language: 'nl', locale: 'nl_NL');

		$this->assertSame(expected: 'not-a-month', actual: $words->monthName(month: 'not-a-month'));
		$this->assertSame(expected: 'maart 2026', actual: $words->monthAndYear(month: '2026-03'));
	}//end testUnreadableMonthIsAnsweredAsGiven()

	/**
	 * A currency the formatter cannot write is written as code and amount, a refund still with its minus.
	 *
	 * @return void
	 */
	public function testAnUnwritableCurrencyIsWrittenPlainly(): void {
		$probe = new \NumberFormatter('nl_NL', \NumberFormatter::CURRENCY);
		if ($probe->formatCurrency(-1.2, "\u{20ac}\u{20ac}") !== false) {
			$this->markTestSkipped('This ICU writes the currency code, so the plain fallback is not reached here.');
		}

		$words = $this->words(language: 'nl', locale: 'nl_NL');

		$this->assertSame(expected: "\u{2212}\u{20ac}\u{20ac} 1.20", actual: $words->money(amount: -1.2, currency: "\u{20ac}\u{20ac}"));
	}//end testAnUnwritableCurrencyIsWrittenPlainly()
}//end class
