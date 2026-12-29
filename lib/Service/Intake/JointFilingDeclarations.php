<?php

/**
 * The joint filings a set of case type rows declares.
 *
 * A case type offers residents a filing together with a co-applicant by
 * declaring `portalJointFiling` (label, summary and the name field's label).
 * This turns the declarations into what the citizen manifest builds its
 * create actions from ({@see \OCA\Dossiq\Portal\JointFilingAction}).
 * Configuration, not code: no procedure is named here (decision 182). Pure:
 * {@see IntakeCaseTypes::jointFilings()} does the read.
 *
 * Only the current version is offered. A draft and a version another one
 * supersedes are left out, so a resident never files on a type the
 * organisation has replaced, and two current rows of one identifier offer one
 * start point. A declaration without a label offers nothing: the start point
 * would have no name.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Service\Support\ReferenceId;

/**
 * Turns case type rows into the joint filings they declare.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
 */
class JointFilingDeclarations {

	/**
	 * The case type key that declares the joint filing.
	 */
	public const KEY = 'portalJointFiling';

	/**
	 * The words a declaration carries.
	 */
	private const WORDS = ['label', 'summary', 'nameLabel'];

	/**
	 * The filings the rows declare, one per identifier, in row order.
	 *
	 * @param array<int, mixed> $rows The case type rows.
	 *
	 * @return array<int, array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function filings(array $rows): array {
		$byIdentifier = [];
		foreach (array_filter($rows, 'is_array') as $row) {
			$filing = $this->filingOf(row: $row);
			if ($filing === null) {
				continue;
			}

			$key = $filing['identifier'];
			if ($key === '') {
				$key = $filing['caseType'];
			}

			$byIdentifier[$key] ??= $filing;
		}

		return array_values($byIdentifier);
	}//end filings()

	/**
	 * The filing one current case type row declares, or null.
	 *
	 * @param array<string, mixed> $row The case type.
	 *
	 * @return array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}|null
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function filingOf(array $row): ?array {
		$declared = ($row[self::KEY] ?? null);
		$replaced = (self::trimmed(value: ($row['supersededBy'] ?? null)) !== '');
		if (is_array($declared) === false || ($row['isDraft'] ?? false) === true || $replaced === true) {
			return null;
		}

		$filing = ([
			'caseType' => (new ReferenceId())->idOf(value: $row),
			'identifier' => self::trimmed(value: ($row['identifier'] ?? null)),
		] + $this->filingWords(declared: $declared));

		if ($filing['caseType'] === '' || $filing['label'] === '') {
			return null;
		}

		return $filing;
	}//end filingOf()

	/**
	 * The declared words of a filing, each trimmed, in the declared order.
	 *
	 * @param array<string, mixed> $declared The declaration.
	 *
	 * @return array<string, string>
	 */
	private function filingWords(array $declared): array {
		$words = [];
		foreach (self::WORDS as $word) {
			$words[$word] = self::trimmed(value: ($declared[$word] ?? null));
		}

		return $words;
	}//end filingWords()

	/**
	 * Text trimmed; anything else reads as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function trimmed(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end trimmed()
}//end class
