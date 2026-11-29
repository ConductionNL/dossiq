<?php

/**
 * Dossiq PortalFeeCases
 *
 * Finds the case a portal resident asks to pay for, by the reference they
 * were shown, and only when it is theirs. The reference is the case number,
 * the reference the request had before it became a case, or the case uuid:
 * the same three portaliq's destination lookup tries. A case that does not
 * carry the asserted subject in `portalSubject` is not found, so the pay
 * route tells nobody whether a case number exists.
 *
 * The read is unscoped because a portal subject is no Nextcloud user; the
 * subject check below is the boundary (ADR-005).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The resident's own case by the reference they quote.
 */
class PortalFeeCases {
	use SearchesObjects;

	/**
	 * The case properties a resident's reference can match, in order.
	 *
	 * @var array<int, string>
	 */
	private const REFERENCE_FIELDS = ['identifier', 'externalReference'];

	/**
	 * A case uuid.
	 *
	 * @var string
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The register, the case schema and the object service.
	 * @param LoggerInterface $logger          Records a store that cannot be read.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The subject's own case with this reference, or null.
	 *
	 * @param string $subjectRef The asserted portal subject.
	 * @param string $reference  The case number, earlier reference or uuid.
	 *
	 * @return array<string, mixed>|null The case, with its uuid under `id`.
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	public function ownCase(string $subjectRef, string $reference): ?array {
		$subjectRef = trim($subjectRef);
		$reference  = trim($reference);
		if ($subjectRef === '' || $reference === '') {
			return null;
		}

		foreach ($this->filtersFor(reference: $reference) as $filter) {
			$found = $this->firstOwned(
				rows: $this->rows(filters: (['portalSubject' => $subjectRef] + $filter)),
				subjectRef: $subjectRef,
				filter: $filter
			);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end ownCase()

	/**
	 * The filters to try for a reference: each reference field, and the uuid when it is one.
	 *
	 * @param string $reference The reference.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function filtersFor(string $reference): array {
		$filters = [];
		foreach (self::REFERENCE_FIELDS as $field) {
			$filters[] = [$field => $reference];
		}

		if (preg_match(self::UUID, $reference) === 1) {
			$filters[] = ['id' => strtolower($reference)];
		}

		return $filters;
	}//end filtersFor()

	/**
	 * The first row that is the subject's and matches the filter exactly.
	 *
	 * The search already filters; the check is repeated here so a store that
	 * ignores a filter cannot hand out someone else's case.
	 *
	 * @param array<int, mixed>     $rows       The rows the search returned.
	 * @param string                $subjectRef The asserted subject.
	 * @param array<string, string> $filter     The reference filter.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function firstOwned(array $rows, string $subjectRef, array $filter): ?array {
		$field = (string)array_key_first($filter);
		$value = $filter[$field];
		foreach ($rows as $row) {
			if (is_array($row) === false || (string)($row['portalSubject'] ?? '') !== $subjectRef) {
				continue;
			}

			$row['id'] = $this->uuidOf(row: $row);
			if (strcasecmp((string)($row[$field] ?? ''), $value) === 0) {
				return $row;
			}
		}

		return null;
	}//end firstOwned()

	/**
	 * The row's uuid, from `id` or its `@self` metadata.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	private function uuidOf(array $row): string {
		$id = (string)($row['id'] ?? '');
		if ($id === '' && is_array($row['@self'] ?? null) === true) {
			$id = (string)($row['@self']['id'] ?? '');
		}

		return $id;
	}//end uuidOf()

	/**
	 * Cases matching the filters, read regardless of the caller; none when the store cannot be read.
	 *
	 * @param array<string, string> $filters The filters.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md#requirement-a-resident-pays-the-fee-of-the-case-they-filed-through-dossiqs-pay-action-req-pfp-001
	 */
	protected function rows(array $filters): array {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		try {
			return $this->searchObjectsAsArraysUnscoped(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ($filters + ['_limit' => 2])
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the case a resident asks to pay for could not be read', ['exception' => $e]);
			return [];
		}
	}//end rows()
}//end class
