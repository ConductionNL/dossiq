<?php

/**
 * Settles the obligation behind an advice request once it no longer holds its case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Service\Obligations\ObligationService;

/**
 * Meets or withdraws the obligation an advice request kept open.
 *
 * `withdrawn` is a withdrawal and everything else that stops the request
 * blocking is a settlement, and the two are never recorded as each other: an
 * advice request nobody answered is not advice that was given. A negative
 * advice nobody has acknowledged keeps the obligation open, so the case stays
 * held until a case worker acknowledges it.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
final class AdviceObligationSettlement {
	/**
	 * Constructor.
	 *
	 * @param ObligationService       $obligations The one mechanism a case waits on.
	 * @param ConsultationStatusRules $rules       The blocking rule.
	 */
	public function __construct(
		private readonly ObligationService $obligations,
		private readonly ConsultationStatusRules $rules = new ConsultationStatusRules(),
	) {
	}//end __construct()

	/**
	 * Settle the obligation behind an advice request that was answered, closed or acknowledged.
	 *
	 * @param string               $consultationId The consultation.
	 * @param array<string, mixed> $row            What the row holds, with the `status` it just moved to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function settle(string $consultationId, array $row): void {
		$row['mandatory'] = true;
		$obligationId     = $this->obligations->idForSource(source: $consultationId);
		if ($this->rules->blocks(consultation: $row) === true || $obligationId === '') {
			return;
		}

		$this->close(obligationId: $obligationId, status: (string)$row['status']);
	}//end settle()

	/**
	 * Withdraw the obligation of a withdrawn request, meet the one of any other settled request.
	 *
	 * @param string $obligationId The obligation.
	 * @param string $status       The status the request reached.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	private function close(string $obligationId, string $status): void {
		if ($status === 'withdrawn') {
			$this->obligations->withdraw(obligationId: $obligationId, reason: 'The advice request was withdrawn.');
			return;
		}

		$this->obligations->meet(obligationId: $obligationId, note: 'The advice request reached ' . $status . '.');
	}//end close()
}//end class
