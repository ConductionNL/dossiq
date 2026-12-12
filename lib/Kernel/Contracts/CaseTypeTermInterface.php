<?php

/**
 * Contract of CaseTypeTerm
 *
 * The public surface of CaseTypeTerm that other components call, so they depend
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

use OCA\Dossiq\Exception\RefusedException;

/**
 * Contract of CaseTypeTerm.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseTypeTermInterface {

	/**
	 * Extend a case's statutory term once, by its case type's extension period.
	 *
	 * For a Woo request that is one extension of at most two weeks (Woo art. 4.4 lid 2); the length
	 * is the definition's `extensionCapacity`. The extension goes through the
	 * term engine on the case's statutory term:
	 * the new end is rolled there, the one-extension ceiling is the term
	 * definition's and is read from the term instance (so it holds whatever
	 * the case schema keeps), and the case's deadline follows the term. The
	 * reason is the `verleng` event's rationale. Nothing is written onto the
	 * case here.
	 *
	 * @param string $caseType  The case type slug the term definition binds to
	 * @param string $caseId    The case UUID
	 * @param string $reason    Mandatory reason for the extension
	 * @param string $ruleScope The prefix of the published refusal rules (e.g. 'woo')
	 *
	 * @return array<string, mixed> The new deadline, with `expectedResolution` kept as an alias
	 *
	 * @throws RefusedException When there is no term to extend, or the extension is refused
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#requirement-woo-deadline-tracking-and-extension
	 */
	public function extendTermOfCase(string $caseType, string $caseId, string $reason, string $ruleScope='term'): array;
}//end interface
