<?php

/**
 * Dossiq case-number service.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\CaseNumberServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\Dossiq\Service\Support\SystemOperation;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Gives a case its number when OpenRegister has not.
 *
 * THE NUMBER IS DECLARED, NOT COMPUTED, AND THAT IS WHY THIS EXISTS.
 * `case.identifier` carries `x-openregister-generated` (sequence `case`,
 * format `{year}-{seq:4}`, `resetOn: year`), so on an OpenRegister that reads
 * that annotation this service never writes anything: it reads the case back,
 * finds the number already there, and returns. On an OpenRegister that
 * predates the annotation, an unknown `x-` key on a property is simply not
 * read, every case is filed without a number, and no gate in dossiq can see
 * it, because the silence is in the register rather than at import.
 *
 * That version boundary MOVED with this change and the hedge moved with it.
 * The service was written against an engine whose `x-openregister-calculations`
 * did not know the `sequence` operator; the calculation entry is gone
 * (openregister#3785 supersedes it) and the boundary is now the annotation.
 *
 * So this is a BACKFILL, not a second numbering scheme. It fills only an empty
 * `identifier` and produces the same shape the annotation renders,
 * `YYYY-NNNN`, off the case's start year. Where the two disagree is the year:
 * the annotation renders the FILING year and this backfill reads the start
 * date, because it has no counter of its own and has to scope its MAX to
 * something the case carries. A case whose start date sits in a different year
 * from its creation is the only case where the two differ, and only on an
 * instance old enough to need the backfill at all.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseNumberService implements CaseNumberServiceInterface {

	use SearchesObjects;

	/**
	 * How wide the sequence half of a case number is.
	 *
	 * Four digits, matching `{seq:4}` in the schema's generated-identifier
	 * format. A year that runs past 9999 cases keeps counting rather than
	 * wrapping, which is what `{seq:n}` does too: a number that repeats is
	 * worse than a number that is five digits long.
	 */
	private const PAD = 4;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register/schema configuration and the ObjectService.
	 * @param LoggerInterface $logger          Logger.
	 * @param SystemOperation $systemOperation Runs the counter write as OpenRegister's system operation.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly SystemOperation $systemOperation = new SystemOperation(),
	) {
	}//end __construct()

	/**
	 * The year a case's number belongs to.
	 *
	 * The calculation reads `year(startDate)`, so this must too. A case filed
	 * without a start date is numbered in the current year, which is the same
	 * year OpenRegister's own `startDate` calculation would have given it
	 * (`coalesce(startDate, now())`).
	 *
	 * @param array<string, mixed> $case The case payload.
	 *
	 * @return int The four-digit year.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function yearOf(array $case): int {
		$startDate = trim((string)($case['startDate'] ?? ''));
		if ($startDate !== '') {
			$parsed = date_create($startDate);
			if ($parsed !== false) {
				return (int)$parsed->format('Y');
			}
		}

		return (int)date('Y');
	}//end yearOf()

	/**
	 * The next free number for a year, given the numbers already handed out.
	 *
	 * Deliberately MAX + 1 rather than COUNT + 1. A count is one deletion away
	 * from handing a live case a number another case already holds, and a case
	 * number that repeats is worse than a gap in the run. Only identifiers of
	 * this year's shape are counted, so a case carrying a legacy identifier
	 * (`BZW-2025-17`) neither raises the sequence nor is disturbed by it.
	 *
	 * @param int           $year        The year to number in.
	 * @param array<string> $identifiers Identifiers already in use.
	 *
	 * @return string The number, e.g. `2026-0042`.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function nextNumber(int $year, array $identifiers): string {
		$prefix = (string)$year . '-';
		$highest = 0;

		foreach ($identifiers as $identifier) {
			$identifier = trim((string)$identifier);
			if (str_starts_with($identifier, $prefix) === false) {
				continue;
			}

			$sequence = substr($identifier, strlen($prefix));
			if (ctype_digit($sequence) === false) {
				continue;
			}

			$highest = max($highest, (int)$sequence);
		}

		return $prefix . str_pad((string)($highest + 1), self::PAD, '0', STR_PAD_LEFT);
	}//end nextNumber()

	/**
	 * Give a case its number, unless it already has one.
	 *
	 * @param array<string, mixed> $case The case as OpenRegister just stored it.
	 *
	 * @return string The number the case now holds, or an empty string when
	 *                nothing was written (it already had one, or the register
	 *                could not be read).
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function assign(array $case): string {
		if (trim((string)($case['identifier'] ?? '')) !== '') {
			return '';
		}

		$caseId = trim((string)($case['id'] ?? ($case['uuid'] ?? '')));
		if ($caseId === '') {
			return '';
		}

		$scope = $this->caseScope();
		if ($scope === null) {
			return '';
		}

		return $this->numberCase(scope: $scope, case: $case);
	}//end assign()

	/**
	 * The object service, register and case schema, or null when OpenRegister
	 * or either setting is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function caseScope(): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end caseScope()

	/**
	 * Give the case the next number of its year and store it.
	 *
	 * A case without a number is readable, editable and closable. It is worth
	 * a warning and not worth losing the case over, so the failure is loud and
	 * the creation stands.
	 *
	 * @param array{0: object, 1: string, 2: string} $scope The object service, register and case schema.
	 * @param array<string, mixed>                   $case  The case, with an id and without a number.
	 *
	 * @return string The number, or '' when it could not be given.
	 */
	private function numberCase(array $scope, array $case): string {
		$caseId = trim((string)($case['id'] ?? ($case['uuid'] ?? '')));
		$year = $this->yearOf(case: $case);

		try {
			$case['identifier'] = $this->nextNumberIn(scope: $scope, year: $year);
			$this->storeNumbered(scope: $scope, case: $case);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not give case ' . $caseId . ' a number: ' . $e->getMessage(),
				['case' => $caseId, 'year' => $year]
			);

			return '';
		}

		return $case['identifier'];
	}//end numberCase()

	/**
	 * The next free number of a year, from the identifiers the register holds.
	 *
	 * @param array{0: object, 1: string, 2: string} $scope The object service, register and case schema.
	 * @param int                                    $year  The case's year.
	 *
	 * @return string
	 */
	private function nextNumberIn(array $scope, int $year): string {
		return $this->nextNumber(
			year: $year,
			identifiers: $this->identifiersInUse(scope: $scope)
		);
	}//end nextNumberIn()

	/**
	 * Store the numbered case.
	 *
	 * @param array{0: object, 1: string, 2: string} $scope The object service, register and case schema.
	 * @param array<string, mixed>                   $case  The case, with its number.
	 *
	 * @return void
	 */
	private function storeNumbered(array $scope, array $case): void {
		// `identifier` is readOnly on the case schema, so OpenRegister refuses this write from the
		// user who made the case (a case made from a mail in the Mail panel stayed without a number).
		$this->systemOperation->run(
			fn () => $this->saveObjectAsArray(
				objectService: $scope[0],
				write: new ObjectWrite(
					register: $scope[1],
					schema: $scope[2],
					object: $case,
					uuid: trim((string)($case['id'] ?? ($case['uuid'] ?? '')))
				)
			)
		);
	}//end storeNumbered()

	/**
	 * Every identifier the register currently holds.
	 *
	 * Deliberately UNFILTERED by year. Filtering on a `startDate` range would
	 * be narrower, but a range filter OpenRegister does not honour answers with
	 * the whole table rather than an error — and {@see self::nextNumber()} reads
	 * only the identifiers of the year it was asked about, so a filter that
	 * silently does nothing costs a slower read and still yields the right
	 * number. A filter that silently does the WRONG thing would yield a
	 * duplicate.
	 *
	 * @param array{0: object, 1: string, 2: string} $scope The OpenRegister ObjectService, register and case schema.
	 *
	 * Read as the system, not as the user who made the case: a user's search
	 * returns only the cases they may see, so MAX + 1 over it handed a case
	 * made from a mail a number another case already held.
	 *
	 * @return array<string> The identifiers in use.
	 */
	private function identifiersInUse(array $scope): array {
		$rows = [];
		$this->systemOperation->run(
			function () use ($scope, &$rows): void {
				$rows = $this->searchObjectsAsArrays(
					objectService: $scope[0],
					register: $scope[1],
					schema: $scope[2],
					filters: ['_limit' => 10000]
				);
			}
		);

		$identifiers = [];
		foreach ($rows as $row) {
			$identifier = trim((string)($row['identifier'] ?? ''));
			if ($identifier !== '') {
				$identifiers[] = $identifier;
			}
		}

		return $identifiers;
	}//end identifiersInUse()
}//end class
