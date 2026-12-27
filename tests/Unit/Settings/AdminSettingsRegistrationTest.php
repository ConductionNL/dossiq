<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Sections\SettingsSection;
use OCA\Dossiq\Settings\AdminSettings;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * How Dossiq registers its administration page with Nextcloud: under the
 * admin settings only, in a section of its own.
 */
class AdminSettingsRegistrationTest extends TestCase {

	/**
	 * The parsed appinfo/info.xml.
	 *
	 * @return \SimpleXMLElement
	 */
	private function info(): \SimpleXMLElement {
		$xml = simplexml_load_file(filename: __DIR__ . '/../../../appinfo/info.xml');
		$this->assertInstanceOf(expected: \SimpleXMLElement::class, actual: $xml);

		return $xml;
	}//end info()

	/**
	 * The class names an info.xml settings element lists.
	 *
	 * @param \SimpleXMLElement $nodes The matching elements.
	 *
	 * @return string[]
	 */
	private function classes(\SimpleXMLElement $nodes): array {
		$classes = [];
		foreach ($nodes as $node) {
			$classes[] = (string) $node;
		}

		return $classes;
	}//end classes()

	/**
	 * The app declares its settings page and its section under the admin
	 * settings, and the page names the section it declares.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function testTheAdminPageIsRegisteredInItsOwnAdminSection(): void {
		$settings = $this->info()->settings;

		$this->assertSame(expected: [AdminSettings::class], actual: $this->classes(nodes: $settings->admin));
		$this->assertSame(expected: [SettingsSection::class], actual: $this->classes(nodes: $settings->{'admin-section'}));

		$section = new SettingsSection(
			l: $this->createMock(originalClassName: IL10N::class),
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class)
		);
		$settingsPage = (new \ReflectionClass(objectOrClass: AdminSettings::class))->newInstanceWithoutConstructor();

		$this->assertSame(expected: $section->getID(), actual: $settingsPage->getSection());
	}//end testTheAdminPageIsRegisteredInItsOwnAdminSection()

	/**
	 * Nothing is registered under the personal settings, so no Dossiq entry
	 * appears in a regular user's settings navigation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function testNoPersonalSettingsEntryExists(): void {
		$settings = $this->info()->settings;

		$this->assertCount(expectedCount: 0, haystack: $settings->personal);
		$this->assertCount(expectedCount: 0, haystack: $settings->{'personal-section'});
	}//end testNoPersonalSettingsEntryExists()
}//end class
