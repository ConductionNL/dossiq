<?php

/**
 * MoneyConfigKeys Unit Tests
 *
 * The current money config keys stay stable, and each maps to the
 * procedure-named key it replaces, so an install that has not run the upgrade
 * repair keeps reading its stored value.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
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
 * @spec openspec/specs/case-money-is-configuration/spec.md (REQ-DQM-003)
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\MoneyConfigKeys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MoneyConfigKeys.
 */
#[CoversClass(MoneyConfigKeys::class)]
class MoneyConfigKeysTest extends TestCase {

	/**
	 * Each current key is the stored name, so a rename would orphan saved settings.
	 *
	 * @return void
	 */
	public function testCurrentKeysKeepTheirStoredNames(): void {
		self::assertSame(expected: 'accruing_amount_schema', actual: MoneyConfigKeys::ACCRUING_AMOUNT_SCHEMA);
		self::assertSame(expected: 'payout_schema', actual: MoneyConfigKeys::PAYOUT_SCHEMA);
		self::assertSame(expected: 'payout_callback_secret', actual: MoneyConfigKeys::PAYOUT_CALLBACK_SECRET_KEY);
		self::assertSame(expected: 'notice_of_default_schema', actual: MoneyConfigKeys::NOTICE_OF_DEFAULT_SCHEMA);
	}

	/**
	 * Every current key names the legacy key it replaces.
	 *
	 * @return void
	 */
	public function testEachCurrentKeyMapsToItsLegacyKey(): void {
		self::assertSame(
			expected: [
				'accruing_amount_schema'   => 'dwangsom_berekening_schema',
				'payout_schema'            => 'dwangsom_uitbetaling_schema',
				'payout_callback_secret'   => 'dwangsom_callback_secret',
				'notice_of_default_schema' => 'ingebrekestelling_schema',
			],
			actual: MoneyConfigKeys::LEGACY_KEYS
		);
	}

	/**
	 * No key is its own legacy name, and no two keys share a legacy name.
	 *
	 * @return void
	 */
	public function testLegacyKeysAreDistinctFromCurrentOnes(): void {
		$legacy = array_values(MoneyConfigKeys::LEGACY_KEYS);

		self::assertCount(expectedCount: count($legacy), haystack: array_unique($legacy));
		self::assertSame(expected: [], actual: array_intersect($legacy, array_keys(MoneyConfigKeys::LEGACY_KEYS)));
	}
}
