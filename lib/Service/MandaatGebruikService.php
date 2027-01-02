<?php

/**
 * Dossiq MandaatGebruikService.
 *
 * Append-only audit log of mandate uses. Once logged a row is immutable
 * at the application level (the OpenRegister CRUD itself does not enforce
 * this; no dossiq controller exposes an update or delete of these rows,
 * see {@see MandaatMatrixController}).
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
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\MandaatGebruikServiceInterface;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Immutable audit log for mandate uses.
 *
 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
 */
class MandaatGebruikService implements MandaatGebruikServiceInterface {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings.
	 * @param LoggerInterface $logger Logger.
	 * @param DecidiqMandates|null $decidiq The uses decidiq recorded, read beside the local rows.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?DecidiqMandates $decidiq = null,
	) {
	}//end __construct()

	/**
	 * Log a mandate use.
	 *
	 * @param array{caseId: string, decisionId: string, mandateId: string, userId: string} $use Who used which mandate
	 *                                        for which decision on which case.
	 * @param array<string, mixed> $snapshots The role at decision time as `roleSnapshot` and the terms that
	 *                                        applied as `conditionsApplied`; either may be absent.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
	 */
	public function logMandaatGebruik(array $use, array $snapshots = []): array {
		return $this->storeUse(
			row: [
				'caseId' => $use['caseId'],
				'decisionId' => $use['decisionId'],
				'mandateId' => $use['mandateId'],
				'userId' => $use['userId'],
				'moment' => (new DateTimeImmutable())->format('Y-m-d\TH:i:sP'),
				'roleOnMomentFromDecision' => ($snapshots['roleSnapshot'] ?? []),
				'usedTerms' => ($snapshots['conditionsApplied'] ?? []),
				'mandateVersionId' => $use['mandateId'],
			]
		);
	}//end logMandaatGebruik()

	/**
	 * Store one mandate-use row; the row itself is the answer when nothing is configured or the save fails.
	 *
	 * @param array<string, mixed> $row The mandate-use row.
	 *
	 * @return array<string, mixed>
	 */
	private function storeUse(array $row): array {
		$target = $this->target();
		if ($target === null) {
			return [];
		}

		[$objectService, $register, $schema] = $target;

		try {
			$saved = $this->saveObjectAsArray(
				objectService: $objectService,
				write: new ObjectWrite(register: $register, schema: $schema, object: $row)
			);
			return ($saved ?? $row);
		} catch (\Throwable $e) {
			$this->logger->error('MandaatGebruik log failed', ['caseId' => $row['caseId'], 'error' => $e->getMessage()]);
			return $row;
		}
	}//end storeUse()

	/**
	 * Retrieve the decision audit trail for a case.
	 *
	 * @param string $caseId Case id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	#[Override]
	public function getDecisionAuditTrail(string $caseId): array {
		$rows = $this->usageRows(filters: ['caseId' => $caseId]);
		foreach (($this->decidiq?->usesOf(caseId: $caseId) ?? []) as $use) {
			$rows[] = self::decidiqUse(use: (array)$use, caseId: $caseId);
		}

		return $rows;
	}//end getDecisionAuditTrail()

	/**
	 * A use decidiq recorded, in the shape of a local usage row.
	 *
	 * Running beside the local matrix (design.md section 4), the trail reads
	 * both: the local rows first, then decidiq's, each marked with its source.
	 *
	 * @param array<string, mixed> $use    The use row decidiq answered.
	 * @param string               $caseId The case.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	private static function decidiqUse(array $use, string $caseId): array {
		$cents = null;
		if (is_numeric($use['amount'] ?? null) === true) {
			$cents = (int)round(((float)$use['amount'] * 100.0));
		}

		return [
			'id'          => (string)($use['id'] ?? ''),
			'caseId'      => $caseId,
			'mandateId'   => (string)($use['allocation'] ?? ''),
			'userId'      => (string)($use['actor'] ?? ''),
			'moment'      => (string)($use['usedAt'] ?? ''),
			'act'         => (string)($use['act'] ?? ''),
			'amountCents' => $cents,
			'source'      => 'decidiq',
		];
	}//end decidiqUse()

	/**
	 * Retrieve the decisions taken under a mandate in a date range.
	 *
	 * @param string $mandateId Mandate id.
	 * @param DateTimeImmutable|null $from From (inclusive).
	 * @param DateTimeImmutable|null $until Until (inclusive).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-13-mandaat-matrix-05-case-decision-integration/tasks.md
	 */
	public function getDecisionByMandaat(string $mandateId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $until = null): array {
		$rows = $this->mandateRows(mandateId: $mandateId);
		if ($from === null && $until === null) {
			return $rows;
		}

		return $this->filterByDateRange(rows: $rows, range: [$from, $until]);
	}//end getDecisionByMandaat()

	/**
	 * The mandate-usage rows recorded under a mandate; empty when nothing is configured or the search fails.
	 *
	 * @param string $mandateId Mandate id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function mandateRows(string $mandateId): array {
		return $this->usageRows(filters: ['mandateId' => $mandateId]);
	}//end mandateRows()

	/**
	 * The mandate-usage rows matching the filters; empty when nothing is configured or the search fails.
	 *
	 * @param array<string, mixed> $filters The object-field filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function usageRows(array $filters): array {
		$target = $this->target();
		if ($target === null) {
			return [];
		}

		[$objectService, $register, $schema] = $target;

		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: $filters
			);
		} catch (\Throwable $e) {
			return [];
		}
	}//end usageRows()

	/**
	 * Keep only the rows whose `tijdstip` day falls inside the supplied (inclusive) bounds.
	 *
	 * A null bound is not applied, so a row is dropped only by a bound that is actually set.
	 *
	 * @param array<int, array<string, mixed>>                          $rows  The mandate-usage rows.
	 * @param array{0: DateTimeImmutable|null, 1: DateTimeImmutable|null} $range From and until (both inclusive).
	 *
	 * @return array<int, array<string, mixed>> The rows within the range.
	 */
	private function filterByDateRange(array $rows, array $range): array {
		[$from, $until] = $range;
		$out = [];
		foreach ($rows as $row) {
			$when = substr((string)($row['moment'] ?? ''), 0, 10);
			if ($from !== null && $when < $from->format('Y-m-d')) {
				continue;
			}

			if ($until !== null && $when > $until->format('Y-m-d')) {
				continue;
			}

			$out[] = $row;
		}

		return $out;
	}//end filterByDateRange()

	/**
	 * OpenRegister, the register and the mandate-use schema, or null when any is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null
	 */
	private function target(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('mandaat_gebruik_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end target()
}//end class
