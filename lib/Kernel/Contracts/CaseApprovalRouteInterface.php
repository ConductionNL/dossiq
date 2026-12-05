<?php

/**
 * Contract of CaseApprovalRoute.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

use Throwable;

/**
 * Contract of CaseApprovalRoute.
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CaseApprovalRouteInterface {

	/**
	 * The sign-off route a case travels, one row per step, as decidiq holds it.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{routed: bool, yourTurn: bool, steps: array<int, array<string, mixed>>}
	 *         `routed` false and no steps when decidiq is absent or holds no route for the case;
	 *         `yourTurn` whether the reader is the person on an open step.
	 *
	 * @throws Throwable When decidiq or the register cannot be read.
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-policy-note-shows-its-sign-off-route
	 */
	public function forCase(string $caseId): array;

	/**
	 * Record the reader's act (`sign` or `return`) on their own open step of the case's route.
	 *
	 * @param string $caseId  The case uuid.
	 * @param string $act     `sign` or `return`.
	 * @param string $comment The remark; required for `return`.
	 *
	 * @return array<string, mixed> The action decidiq recorded.
	 *
	 * @throws \InvalidArgumentException When the act is unknown, lacks its reason or it is not the reader's turn.
	 * @throws Throwable                 When decidiq refuses or cannot be reached.
	 *
	 * @spec openspec/specs/voorbeeldzaken-navigation/spec.md#requirement-the-signer-on-turn-acts-from-the-notes-header
	 */
	public function record(string $caseId, string $act, string $comment): array;
}//end interface
