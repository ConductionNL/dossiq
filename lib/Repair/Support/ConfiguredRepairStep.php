<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\IAppConfig;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * A repair step that reads OpenRegister through the settings, records in the
 * app config that it ran, and logs what it could not do.
 *
 * The three dependencies every such step takes, declared once.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude A shared constructor for repair steps; no behaviour of its own.
 */
abstract class ConfiguredRepairStep implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Bridge to OpenRegister and the configured register.
	 * @param IAppConfig               $appConfig       Where the step records that it ran.
	 * @param LoggerInterface          $logger          Where what could not be done is named.
	 */
	public function __construct(
		protected readonly SettingsServiceInterface $settingsService,
		protected readonly IAppConfig $appConfig,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
