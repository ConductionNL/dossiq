<?php

/**
 * Contract of IntakeCaseTypes
 *
 * The public surface of IntakeCaseTypes that other components call, so they depend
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
 * Contract of IntakeCaseTypes.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface IntakeCaseTypesInterface {

	/**
	 * Every configured path with the case type it opens.
	 *
	 * @return array<string, string> Path key to case type uuid; a path whose case type is unknown is left out.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-a-portal-filing-must-not-be-held-in-an-intermediate-object
	 */
	public function caseTypes(): array;

	/**
	 * The current version of every case type a resident may start from the portal.
	 *
	 * @return array<int, array<string, mixed>> The case type rows that declare a `portalStart` with a label.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function startable(): array;

	/**
	 * The joint filings the current case types declare (`portalJointFiling`), one per identifier.
	 *
	 * @return array<int, array{caseType: string, identifier: string, label: string, summary: string, nameLabel: string}>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-joint-case-naming-the-co-applicant-req-portal-034
	 */
	public function jointFilings(): array;

	/**
	 * The current case types that take a report filed without an account, as portaliq offers them to an author.
	 *
	 * @return array<int, array{id: string, label: string, register: string, schema: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function reportable(): array;
}//end interface
