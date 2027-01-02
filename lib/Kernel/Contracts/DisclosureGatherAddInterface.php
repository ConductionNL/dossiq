<?php

/**
 * Contract of DisclosureGatherAdd
 *
 * The public surface of DisclosureGatherAdd that other components call, so they depend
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

use OCP\IUser;

/**
 * Contract of DisclosureGatherAdd.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface DisclosureGatherAddInterface {

	/**
	 * Add every pick to the case, each on its own.
	 *
	 * @param array<int, array<string, mixed>> $picks Each `{source, key, location?}`: `key` is the file id,
	 *                                                the other case's document uuid, or integriq's handle.
	 * @param array{caseId: string, terms: string, user: IUser, custodians: array<int, string>} $plan The Woo case uuid, the search terms the picks
	 *                                                were found with, the caller and the recorded plan's custodians; every pick names one.
	 *
	 * @return array<int, array<string, mixed>> One `{key, source, status, documentId, reason, message}` per pick;
	 *         `status` is added, excluded (recorded as an exclusion, such as a duplicate) or refused.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-picked-results-become-documents-on-the-case-req-woo-013
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-every-gathered-document-records-where-it-was-found-req-woo-014
	 */
	public function addPicks(array $picks, array $plan): array;
}//end interface
