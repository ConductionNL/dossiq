<?php

/**
 * Unit tests for QuotaLimitLabel: a quota limit in words, with its unit.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-the-quota-card-and-the-refusal-read-the-same-limits-req-tq-enf-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\QuotaLimitLabel;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Each quota type is worded with its own unit.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\QuotaLimitLabel::class)]
class QuotaLimitLabelTest extends TestCase {

	/**
	 * A localisation that renders its source strings.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$l->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $singular : $plural))
		);

		return $l;
	}//end l10n()

	/**
	 * Users, storage and cases each carry their unit and plural.
	 *
	 * @return void
	 */
	public function testEachQuotaTypeIsWordedWithItsUnit(): void {
		$label = new QuotaLimitLabel();
		$l = $this->l10n();

		$this->assertSame('1 user', $label->label(l: $l, quotaType: 'active_users', limit: 1));
		$this->assertSame('25 users', $label->label(l: $l, quotaType: 'active_users', limit: 25));
		$this->assertSame('500 MB of storage', $label->label(l: $l, quotaType: 'storage_mb', limit: 500));
		$this->assertSame('1 case per month', $label->label(l: $l, quotaType: 'cases_per_month', limit: 1));
		$this->assertSame('40 cases per month', $label->label(l: $l, quotaType: 'cases_per_month', limit: 40));
	}//end testEachQuotaTypeIsWordedWithItsUnit()
}//end class
