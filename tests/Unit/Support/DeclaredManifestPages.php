<?php

/**
 * The manifest's pages, page instances included, as dossiq declares them.
 *
 * Since organisation-register-profile-adoption 2.1 a page can be an instance
 * of a nextcloud-vue page template (`pageInstances[]`), which the library
 * expands at boot. PHP cannot run that expansion, and need not: a PHP test
 * checks what DOSSIQ declares, and on an instance that is the parameters and
 * the override, not the template's own cards. This lists each instance as a
 * page of those parts, so a test that walks `pages[]` keeps checking the
 * widgets an instance carries instead of silently skipping them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Support;

/**
 * Lists the manifest's pages with each page instance as the page dossiq declares.
 */
final class DeclaredManifestPages {
	/**
	 * The pages of a manifest, then one page per instance.
	 *
	 * An instance page carries the instance's id, route, title, register and
	 * schema, the widgets its `widgets` parameter and its override add (not the
	 * ones the override removes), its header actions, and every other key its
	 * override sets on the config (side column, layout).
	 *
	 * @param array<string, mixed> $manifest The decoded manifest.
	 *
	 * @return array<int, array<string, mixed>> The pages.
	 *
	 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
	 */
	public static function of(array $manifest): array {
		$pages = array_values((array)($manifest['pages'] ?? []));
		foreach ((array)($manifest['pageInstances'] ?? []) as $instance) {
			$pages[] = self::instancePage(instance: (array)$instance);
		}

		return $pages;
	}//end of()

	/**
	 * One instance as the page dossiq declares.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/changes/archive/2026-12-01-organisation-register-profile-adoption/tasks.md
	 */
	private static function instancePage(array $instance): array {
		$params   = (array)($instance['params'] ?? []);
		$override = (array)((array)($instance['override'] ?? [])['config'] ?? []);

		$widgets = (array)($params['widgets'] ?? []);
		foreach ((array)($override['widgets'] ?? []) as $widget) {
			if (isset(((array)$widget)['$op']) === true) {
				continue;
			}

			$widgets[] = $widget;
		}

		$config = array_merge(
			$override,
			[
				'register'      => (string)($params['register'] ?? ($instance['register'] ?? '')),
				'schema'        => (string)($params['schema'] ?? ($instance['schema'] ?? '')),
				'headerActions' => (array)($params['headerActions'] ?? []),
				'widgets'       => array_values($widgets),
			]
		);

		return [
			'id'          => (string)($params['id'] ?? ''),
			'route'       => (string)($params['route'] ?? ''),
			'title'       => (string)($params['title'] ?? ''),
			'templateRef' => (string)($instance['templateRef'] ?? ''),
			'config'      => $config,
		];
	}//end instancePage()
}//end class
