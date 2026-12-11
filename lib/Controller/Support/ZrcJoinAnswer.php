<?php

/**
 * The answer a ZaakInformatieObject (a zaak-document join) gives after a create, update or patch (zrc-004).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController}: a join always
 * answers with its immutable aardRelatieWeergave, and a created join also
 * with the registratiedatum the business rules set, unless the mapped answer
 * already carries one. Bodies moved unchanged.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Completes the answer of a zaak-document join.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcJoinAnswer {

	/**
	 * The relation a join always names, from the zaak's side (zrc-004a).
	 *
	 * @var string
	 */
	public const RELATION_DISPLAY = 'Hoort bij, omgekeerd: kent';

	/**
	 * Enrich a ZaakInformatieObject outbound-mapped array with aardRelatieWeergave and registratiedatum.
	 *
	 * @param array $mapped The outbound-mapped data
	 * @param array $body The enriched request body (from business rules)
	 *
	 * @return array The enriched mapped data
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function enrichZioResponse(array $mapped, array $body): array {
		// Zrc-004a: aardRelatieWeergave is always "Hoort bij, omgekeerd: kent".
		$mapped['aardRelatieWeergave'] = self::RELATION_DISPLAY;

		// Zrc-004a: registratiedatum from the enriched body (set by business rules).
		if (isset($body['registrationDate']) === true
			&& isset($mapped['registratiedatum']) === false
		) {
			$mapped['registratiedatum'] = $body['registrationDate'];
		}

		return $mapped;
	}//end enrichZioResponse()

	/**
	 * Enrich a ZaakInformatieObject JSONResponse with aardRelatieWeergave (zrc-004b/c).
	 *
	 * Used for update/patch responses where we intercept the JSONResponse from handleUpdate.
	 *
	 * @param JSONResponse $response The response to enrich
	 *
	 * @return JSONResponse The enriched response
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function enrichZioJsonResponse(JSONResponse $response): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === true) {
			$data['aardRelatieWeergave'] = self::RELATION_DISPLAY;
			$response->setData($data);
		}

		return $response;
	}//end enrichZioJsonResponse()
}//end class
