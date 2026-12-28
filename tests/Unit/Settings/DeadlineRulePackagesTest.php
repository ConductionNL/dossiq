<?php

/**
 * Every shipped deadline rule names dates its case type carries, and the
 * example cases count to the deadline the boards show.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use DateTimeImmutable;
use OCA\Dossiq\Service\Term\AnchoredDeadline;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class DeadlineRulePackagesTest extends TestCase {

	/**
	 * Case fields an anchor may name next to the case type's own properties.
	 *
	 * @var array<int, string>
	 */
	private const CASE_FIELDS = ['startDate', 'endDate', 'receivedAt', 'deadline'];

	/**
	 * Every anchor in every shipped deadline rule is a property of that case type, or a case field.
	 *
	 * @return void
	 */
	public function testEveryAnchorIsADateTheCaseTypeCarries(): void {
		$checked = 0;
		foreach (glob(__DIR__.'/../../../lib/Settings/packages/*/case-type.json') as $file) {
			$package = json_decode((string) file_get_contents($file), true);
			foreach ($this->caseTypesOf(package: $package) as $caseType) {
				if (isset($caseType['deadlineRule']) === false) {
					continue;
				}

				$names = [];
				foreach ($package['propertyDefinitions'] as $property) {
					if ($property['caseType'] === $caseType['id']) {
						$names[] = $property['name'];
					}
				}

				$rule    = $caseType['deadlineRule'];
				$entries = $rule['terms'];
				if (isset($rule['opensAt']) === true) {
					$entries[] = $rule['opensAt'];
				}

				foreach ($entries as $entry) {
					$known = in_array(needle: $entry['anchor'], haystack: array_merge($names, self::CASE_FIELDS), strict: true);
					$this->assertTrue(condition: $known, message: $caseType['identifier'].' anchors on '.$entry['anchor']);
					$checked++;
				}
			}
		}

		$this->assertGreaterThan(expected: 0, actual: $checked);
	}

	/**
	 * The late annual accounts case counts 8 days from adoption, 22 days ago, before the 12 month cap.
	 *
	 * @return void
	 */
	public function testTheLateAnnualAccountsCaseIsTwentyTwoDaysLate(): void {
		$result = $this->computeFor(caseKey: 'kvk-kwakkel-jaarrekening', caseType: 'kvk-deponering-jaarrekening');

		$this->assertSame(expected: $this->day(offset: -22), actual: $result['deadline']);
		$this->assertSame(expected: [true, false], actual: array_column($result['basis'], 'decides'));
	}

	/**
	 * The sole proprietorship that started a week ago has a window from 14 days ago to today (HR-2026-0412 is due today).
	 *
	 * @return void
	 */
	public function testTheRegistrationWindowSitsAroundTheStartOfBusiness(): void {
		$result = $this->computeFor(caseKey: 'kvk-goudenkorst-inschrijving', caseType: 'kvk-inschrijving-eenmanszaak');

		$this->assertSame(expected: $this->day(offset: -14), actual: $result['opensAt']);
		$this->assertSame(expected: $this->day(offset: 0), actual: $result['deadline']);
	}

	/**
	 * Runs the shipped rule of a case type over an example case, with its date offsets resolved to today.
	 *
	 * @param string $caseKey  The example case's key.
	 * @param string $caseType The case type's identifier.
	 *
	 * @return array{deadline: string, opensAt: string, basis: array<int, array<string, mixed>>}
	 */
	private function computeFor(string $caseKey, string $caseType): array {
		$rule = null;
		foreach (glob(__DIR__.'/../../../lib/Settings/packages/*/case-type.json') as $file) {
			$package = json_decode((string) file_get_contents($file), true);
			foreach ($this->caseTypesOf(package: $package) as $declared) {
				if ($declared['identifier'] === $caseType) {
					$rule = $declared['deadlineRule'];
				}
			}
		}

		$this->assertIsArray(actual: $rule);

		$raw = (string) file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json');
		$raw = (string) preg_replace_callback(
			pattern: '/\{\{date:(-?\d+)\}\}/',
			callback: fn (array $match): string => $this->day(offset: (int) $match[1]),
			subject: $raw
		);
		$set = json_decode($raw, true);

		$case = null;
		foreach ($set['objects'] as $object) {
			if (($object['key'] ?? '') === $caseKey) {
				$case = $object['data'];
			}
		}

		$this->assertIsArray(actual: $case);

		return (new AnchoredDeadline())->compute(rule: $rule, case: $case);
	}

	/**
	 * The case types of a package, which holds one case type or a list.
	 *
	 * @param array<string, mixed> $package The package.
	 *
	 * @return array<int, array<string, mixed>> The case types.
	 */
	private function caseTypesOf(array $package): array {
		$caseTypes = ($package['caseType'] ?? []);
		if (isset($caseTypes['id']) === true) {
			return [$caseTypes];
		}

		return $caseTypes;
	}

	/**
	 * Today plus a number of days, as `Y-m-d`.
	 *
	 * @param int $offset The days from today.
	 *
	 * @return string The date.
	 */
	private function day(int $offset): string {
		return (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
	}
}
