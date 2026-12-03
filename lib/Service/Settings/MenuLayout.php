<?php

/**
 * Dossiq settings: the menu layout an instance hands the frontend before its first route.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Settings;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;

/**
 * The structure profile and this instance's overlay on it, as initial state.
 *
 * Both travel as initial state and not over HTTP: the frontend picks its
 * layout file from them before it builds a single route, and a menu that
 * arrives after the first render makes the navigation rebuild in front of the
 * reader. Each value is decided in one place, {@see MenuStructure::normalise()}
 * and {@see MenuOverlay::decode()}; this class reads both from app config and
 * hands them over, so the page controller holds one collaborator for the menu
 * instead of two.
 *
 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-007
 */
final class MenuLayout {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Where an administrator stored the structure and the overlay.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Provide the structure (`simple` or `full`) and the overlay (empty without one).
	 *
	 * @param IInitialState $state The page's initial state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nav-dedup-and-grouping/spec.md#REQ-PNDG-007
	 * @spec openspec/specs/nav-dedup-and-grouping/spec.md
	 */
	public function provideTo(IInitialState $state): void {
		$state->provideInitialState(
			MenuStructure::KEY,
			(new MenuStructure())->normalise(
				stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuStructure::KEY, '')
			)
		);
		$state->provideInitialState(
			MenuOverlay::KEY,
			(new MenuOverlay())->decode(
				stored: $this->appConfig->getValueString(AppIdentity::APP_ID, MenuOverlay::KEY, '')
			)
		);
	}//end provideTo()
}//end class
