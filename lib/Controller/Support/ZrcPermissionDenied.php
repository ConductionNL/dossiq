<?php

/**
 * The 403 answer the ZRC routes give a consumer that lacks a scope or may not read a zaak (zrc-006/zrc-007).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController} (method-decomposition 8zc1),
 * so the controller, the case read access and the write paths' scope check give
 * the same answer from one place. Body unchanged.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;

/**
 * Builds the ZRC permission denied answer.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcPermissionDenied {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The localization service, for the detail text.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The 403 permission_denied answer.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function response(): JSONResponse {
		return new JSONResponse(
			data: [
				'detail' => $this->l10n->t('You do not have the correct permissions for this action.'),
				'code' => 'permission_denied',
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end response()
}//end class
