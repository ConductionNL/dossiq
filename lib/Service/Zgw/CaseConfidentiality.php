<?php

/**
 * Whether a ZGW consumer's read autorisaties reach a zaak's vertrouwelijkheidaanduiding.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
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

namespace OCA\Dossiq\Service\Zgw;

/**
 * The zaken.lezen autorisaties of a consumer and the levels they reach (zrc-006a, zrc-006b).
 *
 * Stateless: it reads only the autorisaties and the level it is given.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CaseConfidentiality {

	/**
	 * Ordered vertrouwelijkheidaanduiding levels for authorization filtering.
	 *
	 * @var array<string, int>
	 */
	public const LEVELS = [
		'openbaar' => 1,
		'beperkt_openbaar' => 2,
		'intern' => 3,
		'zaakvertrouwelijk' => 4,
		'vertrouwelijk' => 5,
		'confidentieel' => 6,
		'geheim' => 7,
		'zeer_geheim' => 8,
	];

	/**
	 * The consumer's autorisaties that grant zaken.lezen.
	 *
	 * @param array $autorisaties The consumer's autorisaties for the zrc.
	 *
	 * @return array
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function readAuthorisations(array $autorisaties): array {
		return array_values(
			array_filter(
				$autorisaties,
				static fn ($auth): bool => in_array('zaken.lezen', ($auth['scopes'] ?? []), true) === true
			)
		);
	}//end readAuthorisations()

	/**
	 * Whether any zaken.lezen autorisatie reaches this vertrouwelijkheidaanduiding.
	 *
	 * An unknown level on the zaak reads as openbaar (1); an autorisatie with no
	 * or an unknown maximum reaches every level.
	 *
	 * @param array $lezenAuths The zaken.lezen autorisaties.
	 * @param mixed $confidentiality The zaak's vertrouwelijkheidaanduiding.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function allows(array $lezenAuths, mixed $confidentiality): bool {
		$caseLevel = self::LEVELS[$confidentiality] ?? 1;
		foreach ($lezenAuths as $auth) {
			$maxVa = $auth['maxVertrouwelijkheidaanduiding'] ?? ($auth['max_vertrouwelijkheidaanduiding'] ?? null);
			$maxLevel = 99;
			if ($maxVa !== null) {
				$maxLevel = self::LEVELS[$maxVa] ?? 99;
			}

			if ($caseLevel <= $maxLevel) {
				return true;
			}
		}

		return false;
	}//end allows()
}//end class
