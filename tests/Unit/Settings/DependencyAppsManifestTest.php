<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Integrations page's Required apps section declares the same apps as the admin tab's list.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Settings\DependencyApps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The manifest's Required apps widget mirrors DependencyApps::APPS.
 *
 * The admin tab reads its dependency list from DependencyApps on the server; the
 * full-profile Integrations page is a manifest page and declares the same apps
 * in its footer widget's props (REQ-ADMIN-021, dossiq#2452). A sibling added to
 * one and not the other would make the two pages disagree about what is missing.
 */
#[CoversClass(\OCA\Dossiq\Settings\DependencyApps::class)]
class DependencyAppsManifestTest extends TestCase {

	/**
	 * Every app, its name and whether it is required, in the same order on both.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-the-page-shows-which-apps-the-connections-need-req-admin-021
	 */
	public function testTheRequiredAppsWidgetDeclaresTheSameAppsAsTheAdminTab(): void {
		$manifest = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../src/manifest.json'),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);

		$declared = null;
		foreach ($manifest['pages'] as $page) {
			if (($page['id'] ?? '') !== 'Integrations') {
				continue;
			}

			foreach (($page['widgets'] ?? []) as $widget) {
				if (($widget['widgetKey'] ?? '') === 'RequiredAppsSection') {
					$declared = $widget['props']['dependencies'];
				}
			}
		}

		self::assertIsArray(actual: $declared, message: 'The Integrations page has no RequiredAppsSection widget.');

		$expected = [];
		foreach (DependencyApps::APPS as $appId => $app) {
			$expected[] = ['id' => $appId, 'name' => $app['name'], 'required' => $app['required']];
		}

		self::assertSame(expected: $expected, actual: $declared);
	}//end testTheRequiredAppsWidgetDeclaresTheSameAppsAsTheAdminTab()
}//end class
