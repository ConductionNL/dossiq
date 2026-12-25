<?php

/**
 * What appinfo/info.xml registers about the app, and what the shell template
 * loads.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * The app's registration in the Nextcloud app list.
 */
class AppInfoRegistrationTest extends TestCase {

	/**
	 * The parsed appinfo/info.xml.
	 *
	 * @return SimpleXMLElement The document
	 */
	private function info(): SimpleXMLElement {
		$source = file_get_contents(filename: __DIR__ . '/../../../appinfo/info.xml');
		self::assertNotFalse(condition: $source);
		$xml = simplexml_load_string(data: (string) $source);
		self::assertNotFalse(condition: $xml);

		return $xml;
	}//end info()

	/**
	 * The app lists as dossiq, named Dossiq in English and Dutch, in the Dossiq namespace.
	 *
	 * @return void
	 */
	public function testTheAppListsAsDossiqInBothLanguagesInItsNamespace(): void {
		$info = $this->info();

		self::assertSame(expected: 'dossiq', actual: (string) $info->id);
		self::assertSame(expected: 'Dossiq', actual: (string) $info->xpath('/info/name[@lang="en"]')[0]);
		self::assertSame(expected: 'Dossiq', actual: (string) $info->xpath('/info/name[@lang="nl"]')[0]);
		self::assertSame(expected: 'Dossiq', actual: (string) $info->namespace);
	}//end testTheAppListsAsDossiqInBothLanguagesInItsNamespace()

	/**
	 * The app declares the Nextcloud range it runs on and the PHP floor it needs.
	 *
	 * @return void
	 */
	public function testTheAppDeclaresItsNextcloudRangeAndPhpFloor(): void {
		$info = $this->info();

		$nextcloud = $info->xpath('/info/dependencies/nextcloud')[0];
		self::assertSame(expected: '32', actual: (string) $nextcloud['min-version']);
		self::assertSame(expected: '35', actual: (string) $nextcloud['max-version']);
		self::assertSame(expected: '8.4', actual: (string) $info->xpath('/info/dependencies/php')[0]['min-version']);
	}//end testTheAppDeclaresItsNextcloudRangeAndPhpFloor()

	/**
	 * The shell template loads the SPA bundle and its stylesheet.
	 *
	 * @return void
	 */
	public function testTheShellTemplateLoadsTheMainBundleAndItsStyles(): void {
		$template = file_get_contents(filename: __DIR__ . '/../../../templates/index.php');
		self::assertNotFalse(condition: $template);

		self::assertStringContainsString(needle: "Util::addScript(\$appId, \$appId . '-main');", haystack: $template);
		self::assertStringContainsString(needle: "Util::addStyle(\$appId, \$appId . '-main');", haystack: $template);
	}//end testTheShellTemplateLoadsTheMainBundleAndItsStyles()
}//end class
