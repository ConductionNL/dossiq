<?php

/**
 * What a grant case asked for and what it was granted, in one block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * The granting of a case's grant as the case page's Verlening section reads
 * it: the scheme applied under, the amount asked for, and the latest decision
 * with its amount, kind and day. The rows are read by the caller.
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
 */
final class GrantingSummary {

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a found object as an array.
	 */
	public function __construct(
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * The title of the scheme an application was made under: a case type
	 * (subsidieregeling-is-a-casetype), its title in the reader's terms.
	 *
	 * @param object|null $objectService OpenRegister's ObjectService, null without OpenRegister.
	 * @param string      $caseTypeId    The case type id.
	 *
	 * @return string The title, '' when it cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
	 */
	public function schemeTitle(?object $objectService, string $caseTypeId): string {
		if ($objectService === null || $caseTypeId === '') {
			return '';
		}

		try {
			$found = $objectService->find($caseTypeId, new ObjectFindOptions(register: AppIdentity::REGISTER_SLUG, schema: 'caseType'));
		} catch (Throwable) {
			return '';
		}

		$caseType = $this->rowNormaliser->normalise(row: $found)['data'];

		return (new LanguageMapText())->textOf(value: ($caseType['title'] ?? null));
	}//end schemeTitle()

	/**
	 * The granting of the case.
	 *
	 * The requested amount is the sum over the case's applications. The
	 * decision is the latest one by decision day (then term start): a
	 * wijzigingsbeschikking replaces the verlening it amends, so its amount is
	 * the one that holds.
	 *
	 * @param list<array<string, mixed>> $applications The case's applications.
	 * @param list<array<string, mixed>> $decisions    The decisions of those applications.
	 * @param string                     $scheme       The title of the scheme applied under, '' when unknown.
	 *
	 * @return array<string, string|float|null> scheme, requestedAmount, decisionNumber, decisionType,
	 *                                           decisionDate, grantedAmount, termStart and termEnd.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3.3
	 */
	public function summaryOf(array $applications, array $decisions, string $scheme): array {
		$requested = null;
		foreach ($applications as $application) {
			$amount = $this->amountOf(value: $application['requestedAmount'] ?? null);
			if ($amount !== null) {
				$requested = round(($requested ?? 0.0) + $amount, 2);
			}
		}

		$latest = $this->latest(decisions: $decisions);

		return [
			'scheme' => $scheme,
			'requestedAmount' => $requested,
			'decisionNumber' => (string)($latest['beschikkingnummer'] ?? ''),
			'decisionType' => (string)($latest['beschikkingtype'] ?? ''),
			'decisionDate' => $this->dayOf(value: $latest['decisionDate'] ?? ($latest['signedOn'] ?? '')),
			'grantedAmount' => $this->amountOf(value: $latest['grantedAmount'] ?? null),
			'termStart' => $this->dayOf(value: $latest['termStart'] ?? ''),
			'termEnd' => $this->dayOf(value: $latest['termEnd'] ?? ''),
		];
	}//end summaryOf()

	/**
	 * The latest decision that is not withdrawn, by decision day then term start.
	 *
	 * @param list<array<string, mixed>> $decisions The decisions.
	 *
	 * @return array<string, mixed> The decision, or [] when there is none.
	 */
	private function latest(array $decisions): array {
		$standing = array_values(array_filter($decisions, fn (array $decision): bool => ($decision['status'] ?? '') !== 'withdrawn'));
		usort(
			$standing,
			fn (array $left, array $right): int => strcmp($this->sortKey(decision: $right), $this->sortKey(decision: $left))
		);

		return ($standing[0] ?? []);
	}//end latest()

	/**
	 * The key a decision sorts on: its decision day, then its term start.
	 *
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return string
	 */
	private function sortKey(array $decision): string {
		return $this->dayOf(value: $decision['decisionDate'] ?? ($decision['signedOn'] ?? '')).'|'.$this->dayOf(value: $decision['termStart'] ?? '');
	}//end sortKey()

	/**
	 * The day of a date or date-time, '' when it is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The day as YYYY-MM-DD.
	 */
	private function dayOf(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		$day = substr((string)$value, 0, 10);
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) !== 1) {
			return '';
		}

		return $day;
	}//end dayOf()

	/**
	 * A stored amount as a number, null when it is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return float|null
	 */
	private function amountOf(mixed $value): ?float {
		if (is_int($value) === false && is_float($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return null;
		}

		return round((float)$value, 2);
	}//end amountOf()
}//end class
