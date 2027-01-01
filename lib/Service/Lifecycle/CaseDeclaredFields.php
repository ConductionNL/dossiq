<?php

/**
 * The field names a case can carry: the case schema's own and its type's attributes.
 *
 * An act that names fields of a case (recording which ones were knowingly
 * left empty) must only accept names that exist, or a typo is stored as a
 * missing field nobody can ever fill and the case reads incomplete for good.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Lifecycle;

use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Support\ReadsMergedRegisterConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers which field names a case declares.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class CaseDeclaredFields {
	use ReadsMergedRegisterConfig;

	/**
	 * The case schema's property names, read once per request.
	 *
	 * @var list<string>|null
	 */
	private ?array $schemaFields = null;

	/**
	 * Constructor.
	 *
	 * @param RegisterFragmentMerger $fragments The register fragment merger.
	 * @param CaseTypeResolver       $caseTypes The case type's attributes.
	 * @param LoggerInterface|null   $logger    Where an unreadable case type is reported.
	 */
	public function __construct(
		private readonly RegisterFragmentMerger $fragments,
		private readonly CaseTypeResolver $caseTypes,
		private readonly ?LoggerInterface $logger = null,
	) {
	}//end __construct()

	/**
	 * The field names this case declares, or null when that cannot be told.
	 *
	 * Null rather than an empty list: a register that cannot be read must not
	 * turn every field into an unknown one.
	 *
	 * @param array<string, mixed> $case The loaded case.
	 *
	 * @return list<string>|null The names, or null.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function namesFor(array $case): ?array {
		$schema = $this->caseSchemaFields();
		if ($schema === null) {
			return null;
		}

		$caseType = $case['caseType'] ?? '';
		if (is_string($caseType) === false || $caseType === '') {
			return array_values(array_unique($schema));
		}

		$declared = $this->declaredNames(caseType: $caseType);
		if ($declared === null) {
			return null;
		}

		return array_values(array_unique([...$schema, ...$declared]));
	}//end namesFor()

	/**
	 * The names of the fields a case type declares, or null when they cannot be read.
	 *
	 * @param string $caseType The case type's id.
	 *
	 * @return array<int, string>|null The names.
	 */
	private function declaredNames(string $caseType): ?array {
		try {
			$rows = $this->caseTypes->propertyDefinitionsFor(caseTypeId: $caseType);
		} catch (Throwable $e) {
			$this->logger?->warning(
				'Case declared fields: the case type\'s field definitions could not be read, the unknown-field check is skipped',
				['caseType' => $caseType, 'exception' => $e->getMessage()]
			);
			return null;
		}

		$names = array_map(static fn (mixed $row): string => trim((string)($row['name'] ?? '')), $rows);

		return array_values(array_filter($names, static fn (string $name): bool => $name !== ''));
	}//end declaredNames()

	/**
	 * The case schema's property names from the shipped register.
	 *
	 * @return list<string>|null The names, or null when the register is unreadable.
	 */
	private function caseSchemaFields(): ?array {
		if ($this->schemaFields !== null) {
			return $this->schemaFields;
		}

		$config     = $this->mergedRegisterConfig();
		$properties = $config['components']['schemas']['case']['properties'] ?? null;
		if (is_array($properties) === false || $properties === []) {
			return null;
		}

		$this->schemaFields = array_map('strval', array_keys($properties));

		return $this->schemaFields;
	}//end caseSchemaFields()
}//end class
