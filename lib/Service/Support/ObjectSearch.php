<?php

/**
 * One OpenRegister object search: where to look, what to match and in which scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

/**
 * The inputs of one object search, as SearchesObjects hands them on.
 *
 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
 */
final class ObjectSearch {

	/**
	 * Constructor.
	 *
	 * @param object               $objectService The OpenRegister ObjectService instance.
	 * @param int|string           $register      Register numeric ID or slug.
	 * @param int|string           $schema        Schema numeric ID or slug.
	 * @param array<string, mixed> $filters       Object-field filters plus pagination keys.
	 * @param array<string, bool>  $scope         The scope-lifting parameters, or none.
	 *
	 * @spec openspec/changes/archive/2026-06-13-complaint-management/tasks.md#task-TASK-CM-02
	 */
	public function __construct(
		public readonly object $objectService,
		public readonly int|string $register,
		public readonly int|string $schema,
		public readonly array $filters,
		public readonly array $scope,
	) {
	}//end __construct()

	/**
	 * Whether the search takes OpenRegister's id search: the schema is a numeric id.
	 *
	 * The register may still be a slug there; OpenRegister's id search resolves
	 * it. Only a schema slug needs the slug search, which resolves the schema
	 * by slug alone and so reads a schema id as a slug that does not exist.
	 *
	 * @return bool True when the id search applies.
	 *
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-numeric-schema-id-takes-the-id-search-whatever-the-register-is-req-sst-002
	 */
	public function bySchemaId(): bool {
		return is_int($this->schema) === true || ctype_digit((string)$this->schema) === true;
	}//end bySchemaId()

	/**
	 * The register as the id search takes it: an id as an int, a slug as given.
	 *
	 * @return int|string The register id, or its slug.
	 *
	 * @spec openspec/specs/or-object-search/spec.md#requirement-a-numeric-schema-id-takes-the-id-search-whatever-the-register-is-req-sst-002
	 */
	public function registerReference(): int|string {
		if (is_int($this->register) === true || ctype_digit((string)$this->register) === true) {
			return (int)$this->register;
		}

		return (string)$this->register;
	}//end registerReference()
}//end class
