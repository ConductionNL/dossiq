<?php

/**
 * DossierRegisters
 *
 * Builds the dossier register reader behind its contract, so the services that
 * read cases name the contract and not the class.
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Custody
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

namespace OCA\Dossiq\Service\Custody;

use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Service\SettingsService;

/**
 * Builds the dossier register reader behind its contract.
 *
 * @spec exclude Structural factory, no functional requirement.
 */
final class DossierRegisters {

	/**
	 * The dossier register reader over a settings service.
	 *
	 * @param SettingsService $settingsService The settings that name the register and its schemas.
	 *
	 * @return DossierRegisterInterface The reader.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public static function over(SettingsService $settingsService): DossierRegisterInterface {
		return new DossierRegister(settingsService: $settingsService);
	}//end over()
}//end class
