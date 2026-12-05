<?php

/**
 * Dossiq Informatieobject Access Guard
 *
 * What is left of dossiq's own enforcement of the ZGW DRC
 * `vertrouwelijkheidaanduiding` (confidentiality) hierarchy. Who may read a
 * document is declared on the informatieobject schema
 * (`x-openregister-classification`, with the tenant's group map written in by
 * DocumentClearanceProjector) and OpenRegister answers it on every caller
 * read; the public-share ceiling is declared there too. What remains here is
 * the upload's check that a submitted level is not below the document type's,
 * made before the file is stored (document-clearance-declared-on-the-schema 3.3).
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T03
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\InformatieobjectAccessGuardInterface;

/**
 * The vertrouwelijkheidaanduiding hierarchy, and the upload's floor check against a document type's level.
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T03
 */
class InformatieobjectAccessGuard implements InformatieobjectAccessGuardInterface {

	/**
	 * Map a classification string to its ordinal in the hierarchy.
	 *
	 * Fails closed: an unknown or empty classification maps to the highest
	 * ordinal so an unclassified document is never accidentally exposed.
	 *
	 * @param string $level The vertrouwelijkheidaanduiding value.
	 *
	 * @return int Ordinal index (0 = openbaar … 7 = zeer_geheim).
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T03
	 */
	public function ordinalOf(string $level): int {
		$index = array_search($level, self::HIERARCHY, true);
		if ($index === false) {
			return (count(self::HIERARCHY) - 1);
		}

		return (int)$index;
	}//end ordinalOf()

	/**
	 * Reject an attempt to lower a classification below a type's default.
	 *
	 * Per REQ-ZAK-003d a user may override the default classification of an
	 * informatieobjecttype to a MORE restrictive level but never to a LESS
	 * restrictive one.
	 *
	 * @param string $defaultLevel The informatieobjecttype default classification.
	 * @param string $requestedLevel The level the user requested.
	 *
	 * @return bool True when the requested level is allowed (equal or more restrictive).
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T03
	 */
	public function isClassificationAllowed(string $defaultLevel, string $requestedLevel): bool {
		if ($requestedLevel === '') {
			return true;
		}

		return $this->ordinalOf(level: $requestedLevel) >= $this->ordinalOf(level: $defaultLevel);
	}//end isClassificationAllowed()
}//end class
