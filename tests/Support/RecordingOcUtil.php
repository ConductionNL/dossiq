<?php

/**
 * A recording stand-in for Nextcloud's server-internal `OC_Util`.
 *
 * `\OCP\Util::addStyle()` delegates to `\OC_Util::addStyle()`, which a unit
 * test process does not load. Nothing in `lib/` asks whether `OC_Util`
 * exists, so defining it here changes no code path; it only records the call.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

if (class_exists(class: 'OC_Util', autoload: false) === false) {
	// phpcs:ignore Squiz.Classes.ValidClassName.NotCamelCaps,PSR1.Classes.ClassDeclaration.MissingNamespace
	class OC_Util {
		/**
		 * Every addStyle() call, as [application, file, prepend].
		 *
		 * @var array<int, array{0: string, 1: string|null, 2: bool}>
		 */
		public static array $styles = [];

		/**
		 * Record the stylesheet request.
		 *
		 * @param string      $application The app.
		 * @param string|null $file        The stylesheet.
		 * @param bool        $prepend     Whether it goes first.
		 *
		 * @return void
		 */
		public static function addStyle(string $application, ?string $file=null, bool $prepend=false): void {
			self::$styles[] = [$application, $file, $prepend];
		}//end addStyle()
	}//end class
}//end if
