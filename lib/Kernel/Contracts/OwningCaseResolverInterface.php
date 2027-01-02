<?php

/**
 * Contract of OwningCaseResolver
 *
 * The public surface of OwningCaseResolver that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of OwningCaseResolver.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface OwningCaseResolverInterface {

	/**
	 * Resolve the owning case across two hops.
	 *
	 * Some child objects do not reference their case directly. A
	 * `dwangsomBerekening`, for example, carries only `termijnInstance`, and it
	 * is the `termijnInstance` that carries `zaak`. Guarding those endpoints
	 * needs the whole chain, and every unresolvable link must DENY rather than
	 * fall through — a missing intermediate is not permission.
	 *
	 * @param string                                                                              $objectId The child object UUID.
	 * @param array{schemaKey: string, linkField: string, viaSchemaKey: string, caseField?: string} $via      The settings key naming the child's
	 *        schema, the property on the child holding the intermediate ref, the settings key naming the intermediate's schema and the property
	 *        on the intermediate holding the case ref (`case` when left out).
	 *
	 * @return string|null The owning case UUID, or null when unresolvable.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function resolveVia(string $objectId, array $via): ?string;

	/**
	 * Resolve the owning case along a chain of links of any length.
	 *
	 * Each hop names the settings key of a schema and the property on its
	 * object that points at the next object; the last object carries the case
	 * in `$caseField`. Any link that does not resolve answers null (deny).
	 *
	 * @param string                                          $objectId  The first object's UUID.
	 * @param array<int, array{schema: string, link: string}> $hops      The links to follow, first object first.
	 * @param string                                          $schemaKey The settings key of the last object's schema.
	 * @param string                                          $caseField The property on the last object holding the case ref.
	 *
	 * @return string|null The owning case UUID, or null when unresolvable.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function resolveAlong(string $objectId, array $hops, string $schemaKey, string $caseField = 'case'): ?string;
}//end interface
