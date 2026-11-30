<?php

/**
 * Contract of PaymentScheduleRaiser
 *
 * The public surface of PaymentScheduleRaiser that other components call, so they depend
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

use DateTimeImmutable;

/**
 * Contract of PaymentScheduleRaiser.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PaymentScheduleRaiserInterface {

	/**
	 * Raise every due instalment on every decision.
	 *
	 * @param DateTimeImmutable $today The day the run counts as.
	 *
	 * @return int How many instalments were raised.
	 *
	 * @spec openspec/changes/grant-cases-from-application-to-settlement/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	public function raiseDue(DateTimeImmutable $today): int;

	/**
	 * Raise the case's next open instalment now, ahead of its due date.
	 *
	 * @param string            $caseId The case uuid.
	 * @param DateTimeImmutable $today  The day the advance counts as.
	 *
	 * @return array{decisionId: string, instalment: int, label: string, amountCents: int, plannedOn: string, payableId: string}|null
	 *         The raised instalment, or null when none is open.
	 *
	 * @throws \RuntimeException When OpenRegister or the finance app is unavailable, or finance refuses the payout.
	 *
	 * @spec openspec/changes/case-type-declares-its-header-actions/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	public function advanceNext(string $caseId, DateTimeImmutable $today): ?array;
}//end interface
