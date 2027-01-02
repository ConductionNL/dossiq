<?php

/**
 * The periods of a declared cadence within one calendar year.
 *
 * A recurring obligation (an interim report, a yearly inspection) falls due on
 * a calendar its case type declares: `obligationKinds[].cadences` lists, per
 * cadence name, the periods of a year as `{from, to}` month-day pairs. This
 * class turns that declaration into dated periods, so adding a quarterly
 * cadence is a line of configuration rather than a branch in a service.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Obligations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Obligations;

use OCA\Dossiq\Service\CaseDefinition\PackageDirectory;

/**
 * Dates the periods of a cadence an obligation kind declares.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
class CadencePeriods {

	/**
	 * The file in a package that holds its case type.
	 *
	 * @var string
	 */
	public const CASE_TYPE_FILE = 'case-type.json';

	/**
	 * A month and day within a year, as a cadence period declares it.
	 *
	 * @var string
	 */
	private const MONTH_DAY = '/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/';

	/**
	 * Constructor.
	 *
	 * @param PackageDirectory      $packages    The shipped packages.
	 * @param ObligationDeclaration $declaration What an obligation kind declares.
	 */
	public function __construct(
		private readonly PackageDirectory $packages = new PackageDirectory(),
		private readonly ObligationDeclaration $declaration = new ObligationDeclaration(),
	) {
	}//end __construct()

	/**
	 * The cadences one kind declares in a shipped package, keyed by cadence name.
	 *
	 * An unknown package or kind declares none: a cadence nobody declared has
	 * nothing that falls due.
	 *
	 * @param string $packageId The package whose case type declares the kind.
	 * @param string $kind      The obligation kind.
	 *
	 * @return array<string, list<array{from: string, to: string}>> The cadences.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function declaredFor(string $packageId, string $kind): array {
		$caseType = $this->packageCaseType(packageId: $packageId);

		return ($this->declaration->kindsFor(caseType: $caseType)[$kind]['cadences'] ?? []);
	}//end declaredFor()

	/**
	 * Dates declared `{from, to}` month-day periods within one year.
	 *
	 * A day past the end of its month (29 February outside a leap year) is
	 * read as the month's last day, and a period whose end falls before its
	 * start is left out.
	 *
	 * @param array<mixed> $declared The declared periods.
	 * @param int          $year     The calendar year.
	 *
	 * @return list<array{start: string, end: string}> The dated periods.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function periodsIn(array $declared, int $year): array {
		$periods = [];
		foreach ($declared as $period) {
			$dated = self::periodOf(period: $period, year: $year);
			if ($dated !== null) {
				$periods[] = $dated;
			}
		}

		return $periods;
	}//end periodsIn()

	/**
	 * One declared period as dates in a year, or null when it cannot be dated.
	 *
	 * @param mixed $period The declared period.
	 * @param int   $year   The calendar year.
	 *
	 * @return array{start: string, end: string}|null The dated period.
	 */
	private static function periodOf(mixed $period, int $year): ?array {
		if (is_array($period) === false) {
			return null;
		}

		$start = self::dateIn(monthDay: (string)($period['from'] ?? ''), year: $year);
		$end   = self::dateIn(monthDay: (string)($period['to'] ?? ''), year: $year);
		if ($start === null || $end === null || $end < $start) {
			return null;
		}

		return ['start' => $start, 'end' => $end];
	}//end periodOf()

	/**
	 * The case type a shipped package declares, or an empty row.
	 *
	 * @param string $packageId The package id.
	 *
	 * @return array<string, mixed> The case type row.
	 */
	private function packageCaseType(string $packageId): array {
		$package = $this->packages->read(id: $packageId);
		$json    = ($package['files'][self::CASE_TYPE_FILE] ?? null);
		if (is_string($json) === false) {
			return [];
		}

		$decoded = json_decode($json, true);
		if (is_array($decoded) === false || is_array($decoded['caseType'] ?? null) === false) {
			return [];
		}

		return $decoded['caseType'];
	}//end packageCaseType()

	/**
	 * One `MM-DD` as a date in a year, clamped to the month's last day.
	 *
	 * @param string $monthDay The month and day.
	 * @param int    $year     The calendar year.
	 *
	 * @return string|null The date as `YYYY-MM-DD`, or null when malformed.
	 */
	private static function dateIn(string $monthDay, int $year): ?string {
		if (preg_match(self::MONTH_DAY, trim($monthDay), $parts) !== 1) {
			return null;
		}

		$month   = (int)$parts[1];
		$lastDay = (int)date('t', (int)mktime(0, 0, 0, $month, 1, $year));

		return sprintf('%04d-%02d-%02d', $year, $month, min((int)$parts[2], $lastDay));
	}//end dateIn()
}//end class
