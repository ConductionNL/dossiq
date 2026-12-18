<?php

/**
 * Contract of ZgwBusinessRulesService
 *
 * The public surface of ZgwBusinessRulesService that other components call, so they depend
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

use OCA\Dossiq\Service\ZgwWriteCheck;

/**
 * Contract of ZgwBusinessRulesService.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ZgwBusinessRulesServiceInterface {

	/**
	 * Validate and enrich a request body before saving.
	 *
	 * @param ZgwWriteCheck $write The write: API group, resource, action and body, with the stored object, the
	 *                             ObjectService, the mapping config and the parent and scope flags it carries.
	 *                             The catalogi concept rules enrich its body in place.
	 *
	 * @return array{valid: bool, status: int, detail: string, enrichedBody: array}
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function validate(ZgwWriteCheck $write): array;

	/**
	 * The CT-02b publish guard for the ZGW publish endpoint, which saves a stored type back as published.
	 *
	 * @param string $resource The ZGW resource name
	 * @param array $existingObject The stored type
	 * @param object|null $objectService The OpenRegister ObjectService
	 * @param array|null $mappingConfig The mapping config
	 *
	 * @return array|null The refusal, or null when the publish may proceed
	 *
	 * @spec openspec/changes/archive/2026-11-25-zgw-publish-endpoint-guard/specs/zgw-business-rules-compliance/spec.md
	 */
	public function guardPublishEndpoint(
		string $resource,
		array $existingObject,
		?object $objectService,
		?array $mappingConfig,
	): ?array;
}//end interface
