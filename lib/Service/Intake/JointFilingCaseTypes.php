<?php

/**
 * The case types a resident may file together with a co-applicant.
 *
 * A case type offers it by declaring `portalJointFiling` (label, summary and
 * the name field's label). This reads those declarations for the citizen
 * manifest, which turns each into one create action
 * ({@see \OCA\Dossiq\Portal\JointFilingAction}). Configuration, not code: no
 * procedure is named here (decision 182).
 *
 * Only the current version of a case type is offered: a version another one
 * supersedes, and a draft, are left out, so a resident never files on a type
 * the organisation has replaced. Two current versions of one identifier offer
 * one start point.
 *
 * 🔴 A FAILED READ OFFERS NOTHING AND IS LOGGED. The manifest is built on
 * every portal page, so a broken read must not break the portal; it only
 * leaves the joint start points out.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the case types that declare a joint filing.
 *
 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */
class JointFilingCaseTypes {
	use SearchesObjects;

	/**
	 * The case type key that declares the joint filing.
	 */
	public const KEY = 'portalJointFiling';

	/**
	 * Enough case types for any instance's catalogue.
	 */
	private const LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register, the case type schema and the object service.
	 * @param LoggerInterface          $logger          Says why nothing was read.
	 * @param ReferenceId              $ids             Reads the id out of a row.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ReferenceId $ids = new ReferenceId(),
	) {
	}//end __construct()

	/**
	 * The joint filings the current case types declare, one per identifier.
	 *
	 * @return array<int, array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}>
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function filings(): array {
		$filings = [];
		foreach ($this->caseTypeRows() as $row) {
			$filing = $this->filingOf(row: $row);
			if ($filing === null) {
				continue;
			}

			$key = ($filing['identifier'] !== '') ? $filing['identifier'] : $filing['caseType'];
			if (isset($filings[$key]) === false) {
				$filings[$key] = $filing;
			}
		}

		return array_values($filings);
	}//end filings()

	/**
	 * The filing one case type row declares, or null when it declares none or is not current.
	 *
	 * @param array<string, mixed> $row The case type.
	 *
	 * @return array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}|null
	 *
	 * @spec openspec/changes/a-resident-starts-a-joint-case/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function filingOf(array $row): ?array {
		$declared = ($row[self::KEY] ?? null);
		$id       = $this->ids->idOf(value: $row);
		if (is_array($declared) === false || $id === '' || $this->isCurrent(row: $row) === false) {
			return null;
		}

		$label = $this->text(value: ($declared['label'] ?? ''));
		if ($label === '') {
			return null;
		}

		return [
			'caseType' => $id,
			'identifier' => $this->text(value: ($row['identifier'] ?? '')),
			'label' => $label,
			'summary' => $this->text(value: ($declared['summary'] ?? '')),
			'nameLabel' => $this->text(value: ($declared['nameLabel'] ?? '')),
		];
	}//end filingOf()

	/**
	 * Whether a case type row is the one a resident files on: not a draft, not superseded.
	 *
	 * @param array<string, mixed> $row The case type.
	 *
	 * @return bool
	 */
	private function isCurrent(array $row): bool {
		if (($row['isDraft'] ?? false) === true) {
			return false;
		}

		return $this->text(value: ($row['supersededBy'] ?? '')) === '';
	}//end isCurrent()

	/**
	 * A text value trimmed, or '' for anything that is not text.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * Every case type row, read as the system; none when the store cannot be read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function caseTypeRows(): array {
		$objects  = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema   = (string)$this->settingsService->getConfigValue('case_type_schema');
		if ($objects === null || $register === '' || $schema === '') {
			return [];
		}

		try {
			return $this->searchObjectsAsArraysUnscoped(
				objectService: $objects,
				register: $register,
				schema: $schema,
				filters: ['_limit' => self::LIMIT]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the case types that offer a joint filing could not be read',
				['exception' => $e->getMessage()]
			);
			return [];
		}
	}//end caseTypeRows()
}//end class
