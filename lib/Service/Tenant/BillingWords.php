<?php

/**
 * Dossiq Billing Words
 *
 * Writes the amounts, months and usage lines of a tenant's billing overview
 * in the reader's language and number format.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Tenant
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
 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Tenant;

use IntlDateFormatter;
use NumberFormatter;
use OCP\IL10N;

/**
 * Amounts, month names and event lines in the reader's language.
 *
 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */
class BillingWords {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The reader's language and locale.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * An amount as the reader writes money (€ 1.234,50 in Dutch). A negative
	 * amount leads with a minus sign, as board DqTenant writes a refund (−€ 1,20).
	 *
	 * @param float  $amount   The amount.
	 * @param string $currency ISO-4217 code.
	 *
	 * @return string The amount.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function money(float $amount, string $currency = 'EUR'): string {
		$formatter = new NumberFormatter($this->locale(), NumberFormatter::CURRENCY);
		$written   = $formatter->formatCurrency(abs($amount), $currency);
		if ($written === false) {
			$written = sprintf('%s %.2f', $currency, abs($amount));
		}

		if ($amount < 0) {
			return "\u{2212}" . $written;
		}

		return $written;
	}//end money()

	/**
	 * A count as the reader writes numbers (5.000 in Dutch).
	 *
	 * @param int $count The count.
	 *
	 * @return string The count.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function number(int $count): string {
		$written = (new NumberFormatter($this->locale(), NumberFormatter::DECIMAL))->format($count);
		if ($written === false) {
			return (string)$count;
		}

		return $written;
	}//end number()

	/**
	 * A month's name standing alone ("oktober", "October").
	 *
	 * @param string $month YYYY-MM.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function monthName(string $month): string {
		return $this->formatMonth(month: $month, pattern: 'LLLL');
	}//end monthName()

	/**
	 * A month with its year ("oktober 2026").
	 *
	 * @param string $month YYYY-MM.
	 *
	 * @return string The month and year.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function monthAndYear(string $month): string {
		return $this->formatMonth(month: $month, pattern: 'LLLL y');
	}//end monthAndYear()

	/**
	 * Names joined as a sentence: "september and october", "a, b and c".
	 *
	 * @param array<int, string> $names The names, in order.
	 *
	 * @return string The list.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function listOf(array $names): string {
		if (count($names) < 2) {
			return implode('', $names);
		}

		$last = array_pop($names);

		return $this->l10n->t('%1$s and %2$s', [implode(', ', $names), $last]);
	}//end listOf()

	/**
	 * One event type's part of a month's line: "1 case € 1,20", "refund −€ 1,20".
	 *
	 * @param string $eventType The billing event type.
	 * @param float  $count     The summed quantity.
	 * @param string $amount    The amount, already written as money.
	 *
	 * @return string The part.
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function eventPart(string $eventType, float $count, string $amount): string {
		$cases = (int)round(abs($count));
		$words = [
			'case_created' => $this->l10n->n('%n case %s', '%n cases %s', $cases, [$amount]),
			'case_closed' => $this->l10n->n('%n case closed %s', '%n cases closed %s', $cases, [$amount]),
			'user_activated' => $this->l10n->n('%n user %s', '%n users %s', $cases, [$amount]),
			'storage_increment' => $this->l10n->t('extra storage %s', [$amount]),
			'api_burst' => $this->l10n->t('burst of API use %s', [$amount]),
			'quota_exceeded' => $this->l10n->t('quota exceeded %s', [$amount]),
			'case_refund' => $this->l10n->t('refund %s', [$amount]),
			'subscription_fee' => $this->l10n->t('monthly fee %s', [$amount]),
		];

		return ($words[$eventType] ?? $eventType . ' ' . $amount);
	}//end eventPart()

	/**
	 * A month written with an ICU pattern in the reader's language.
	 *
	 * @param string $month   YYYY-MM.
	 * @param string $pattern The ICU pattern.
	 *
	 * @return string The month, or the YYYY-MM it was given when it cannot be written.
	 */
	private function formatMonth(string $month, string $pattern): string {
		$time = strtotime($month . '-01T12:00:00Z');
		if ($time === false) {
			return $month;
		}

		$formatter = new IntlDateFormatter($this->l10n->getLanguageCode(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $pattern);
		$written   = $formatter->format($time);
		if ($written === false) {
			return $month;
		}

		return $written;
	}//end formatMonth()

	/**
	 * The reader's locale for numbers, falling back to their language.
	 *
	 * @return string The locale code.
	 */
	private function locale(): string {
		$locale = $this->l10n->getLocaleCode();
		if ($locale === '') {
			return $this->l10n->getLanguageCode();
		}

		return $locale;
	}//end locale()
}//end class
