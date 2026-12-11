<?php

/**
 * Dossiq AssessmentActs
 *
 * Stores a case's document assessments in one write, a refused ground answered as such.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DocumentAssessmentServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The bulk write of a case's document assessments.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class AssessmentActs {

	/**
	 * Constructor.
	 *
	 * @param DocumentAssessmentServiceInterface $assessmentService Document assessment service.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly DocumentAssessmentServiceInterface $assessmentService,
	) {
	}//end __construct()

	/**
	 * Store the assessments; a refusal answers its rule and status, an invalid one 400, a refused ground 422.
	 *
	 * @param string $caseId      The case.
	 * @param mixed  $assessments The posted assessments.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function bulkUpsert(string $caseId, mixed $assessments): JSONResponse {
		try {
			$result = $this->assessmentService->bulkUpsert(
				caseId: $caseId,
				assessments: $assessments,
			);
		} catch (RefusedException $e) {
			return new JSONResponse(['error' => $e->getRule(), 'message' => $e->getMessage()], $e->getStatus());
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		// An assessment that cites a ground the settled list refuses was not
		// stored. Answering 200 would read as success to a caller that only
		// checks the status (woo-refusal-grounds-list, REQ-WRG-005).
		$status = Http::STATUS_OK;
		if (empty($result['errors']) === false) {
			$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return new JSONResponse($result, $status);
	}//end bulkUpsert()
}//end class
