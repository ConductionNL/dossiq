<?php

/**
 * Every company of the KvK set takes its register profile from the cast.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/kvk-example-set-company-profile/specs/example-set-kvk-company-profile/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Each kvkCompany of the KvK set quotes the profile fields of the cast entry it names.
 *
 * @spec openspec/changes/kvk-example-set-company-profile/specs/example-set-kvk-company-profile/spec.md
 */
class KvkCompaniesQuoteTheirProfileTest extends TestCase {

	private const FIELDS = [
		'legalStatus',
		'statutorySeat',
		'financialYearEnd',
		'activityCodes',
		'establishments',
		'officers',
		'beneficialOwners',
		'relatedOrganisations',
	];

	/**
	 * Every kvkCompany quotes each profile field whole from its own cast entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-example-set-company-profile/specs/example-set-kvk-company-profile/spec.md
	 */
	public function testEveryCompanyQuotesItsProfile(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);
		self::assertIsArray(actual: $set, message: 'The KvK set must parse.');

		$companies = array_filter(
			$set['objects'],
			static fn (array $object): bool => ($object['schema'] ?? null) === 'kvkCompany'
		);
		self::assertCount(expectedCount: 8, haystack: $companies, message: 'The KvK set ships eight companies.');

		foreach ($companies as $company) {
			$matched = preg_match('/^\{\{cast:(\w+)\.kvk\}\}$/', (string)($company['data']['kvkNumber'] ?? ''), $match);
			self::assertSame(expected: 1, actual: $matched, message: $company['key'] . ' must take its KvK number from the cast.');
			foreach (self::FIELDS as $field) {
				self::assertSame(
					expected: '{{cast:' . $match[1] . '.' . $field . '}}',
					actual: $company['data'][$field] ?? null,
					message: $company['key'] . ' must quote ' . $field . ' whole from its cast entry.'
				);
			}
		}
	}
}
