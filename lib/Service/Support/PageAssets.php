<?php

/**
 * Dossiq support: the scripts, styles and translations a page loads, added in one place.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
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

namespace OCA\Dossiq\Service\Support;

use OCP\Util;

/**
 * Nextcloud's page-asset calls, asked of an instance.
 *
 * `\OCP\Util::addScript()`, `addStyle()` and `addTranslations()` are static and
 * have no injectable counterpart, so the Dashboard widget, the Mail listener and
 * the Files surface each carried a StaticAccess suppression to call them. They
 * ask this instance instead, and the static calls live here, behind the one
 * suppression left. Each method hands its arguments through unchanged.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Nextcloud's Util page-asset API is static
 * by design and has no instance to inject; this class is the single place dossiq
 * calls it.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
final class PageAssets {

	/**
	 * Add an app's script to the page being rendered.
	 *
	 * @param string $application The app the script belongs to.
	 * @param string $file        The script, without its extension.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function addScript(string $application, string $file): void {
		Util::addScript(application: $application, file: $file);
	}//end addScript()

	/**
	 * Add an app's stylesheet to the page being rendered.
	 *
	 * @param string $application The app the stylesheet belongs to.
	 * @param string $file        The stylesheet, without its extension.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function addStyle(string $application, string $file): void {
		Util::addStyle(application: $application, file: $file);
	}//end addStyle()

	/**
	 * Add an app's translations to the page being rendered.
	 *
	 * @param string $application The app whose translations load.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function addTranslations(string $application): void {
		Util::addTranslations(application: $application);
	}//end addTranslations()
}//end class
