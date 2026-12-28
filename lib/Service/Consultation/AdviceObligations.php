<?php

/**
 * The obligation a mandatory advice request places, and what happens to it when the request is refused.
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

/**
 * Places the obligation that mirrors a mandatory advice request, and takes back a refused request.
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
 *
 * The consultation stays the surface a handler works with, and the obligation
 * is what the transition engine reads: one of them has to be the record of "is
 * this case still waiting", and it is the obligation, because a fee and an
 * inspection will never be consultations.
 */
class AdviceObligations {

	/**
	 * Constructor.
	 *
	 * @param ConsultationRecords     $records The consultation repository and the obligations.
	 * @param ConsultationStatusRules $rules   Builds the obligation a consultation mirrors.
	 */
	public function __construct(
		private readonly ConsultationRecords $records,
		private readonly ConsultationStatusRules $rules,
	) {
	}//end __construct()

	/**
	 * Place the obligation that mirrors a mandatory advice request.
	 *
	 * A failure to place it does NOT fail the consultation. The advice request
	 * exists and the department has been asked; `ObligationService` logs what
	 * went wrong.
	 *
	 * @param string               $consultationId The consultation just created.
	 * @param array<string, mixed> $data           The consultation payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function place(string $consultationId, array $data): void {
		$obligation = $this->rules->mirroringObligation(consultationId: $consultationId, data: $data);
		if ($obligation === null) {
			return;
		}

		// What it withholds is the case type's to declare, as for an intake
		// obligation; without a declaration it blocks the closing statuses.
		$blocks = $this->records->repository->declaredObligationBlocks(caseId: $obligation['case'], kind: $obligation['kind']);
		if ($blocks !== []) {
			$obligation['blocks'] = $blocks;
		}

		$this->records->obligations->place(obligation: $obligation);
	}//end place()

	/**
	 * Take back a consultation whose advice Decision was refused, or hold the case when that fails.
	 *
	 * The row was saved first because the raise needs its id. When it cannot be
	 * deleted again, the obligation is placed after all: an open mandatory
	 * request that withholds nothing would let the case move on (live, 7 Dec).
	 *
	 * @param string               $consultationId The saved consultation's id.
	 * @param array<string, mixed> $data           The consultation payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function withdrawOrHold(string $consultationId, array $data): void {
		if ($this->records->repository->withdrawRefused(consultationId: $consultationId) === false) {
			$this->place(consultationId: $consultationId, data: $data);
		}
	}//end withdrawOrHold()
}//end class
