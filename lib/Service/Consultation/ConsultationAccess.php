<?php

/**
 * Dossiq ConsultationAccess.
 *
 * The outcome of one consultation authorization attempt: either a ready-made
 * error response (401/404/403) or the resolved consultation the caller is
 * allowed to act on. Carrying both in a single value lets a controller
 * collapse the authenticate → load → authorize preamble into one call and one
 * branch, instead of repeating three branches in every endpoint.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Result of a consultation authorization attempt.
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-04
 */
class ConsultationAccess {
	/**
	 * Constructor.
	 *
	 * @param JSONResponse|null $error The denial response, or null when authorized.
	 * @param array<string, mixed> $consultation The resolved consultation when authorized.
	 * @param string $uid The authorized caller's user id, empty when refused.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?JSONResponse $error = null,
		public readonly array $consultation = [],
		public readonly string $uid = '',
	) {
	}//end __construct()
}//end class
