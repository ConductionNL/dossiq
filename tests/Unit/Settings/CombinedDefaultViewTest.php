<?php

/**
 * The Cases page's combined default view is its two chips merged.
 *
 * `mine-overdue` is not a third definition of "mine" or "overdue": it is the
 * My cases chip and the Deadline passed chip at once. Written out by hand, the
 * three drift apart the first time one chip gains a filter, and the combined
 * view then shows cases neither chip would.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-lists/spec.md#scenario-a-default-is-two-chips-combined
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads src/manifest.json.
 */
#[CoversNothing]
class CombinedDefaultViewTest extends TestCase {
	/**
	 * The app manifest.
	 *
	 * @var string
	 */
	private const MANIFEST = __DIR__.'/../../../src/manifest.json';

	/**
	 * Mine, overdue = My cases merged with Deadline passed.
	 *
	 * @spec openspec/specs/case-lists/spec.md#scenario-a-default-is-two-chips-combined
	 *
	 * @return void
	 */
	public function testMineOverdueIsTheMineAndOverdueChipsMerged(): void {
		$views = $this->casesDefaultViews();

		self::assertArrayHasKey(key: 'my-cases', array: $views);
		self::assertArrayHasKey(key: 'deadline-passed', array: $views);
		self::assertArrayHasKey(key: 'mine-overdue', array: $views);

		$merged = array_merge($views['my-cases']['filters'], $views['deadline-passed']['filters']);
		ksort($merged);
		$combined = $views['mine-overdue']['filters'];
		ksort($combined);

		self::assertSame(expected: $merged, actual: $combined);
	}//end testMineOverdueIsTheMineAndOverdueChipsMerged()

	/**
	 * The Cases page's default saved views, by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function casesDefaultViews(): array {
		$manifest = json_decode((string) file_get_contents(self::MANIFEST), true, 512, JSON_THROW_ON_ERROR);
		foreach ($manifest['pages'] as $page) {
			if (($page['id'] ?? '') !== 'Cases') {
				continue;
			}

			$views = [];
			foreach ($page['config']['defaultSavedViews'] as $view) {
				$views[$view['slug']] = $view;
			}

			return $views;
		}

		self::fail(message: 'The manifest has no Cases page.');
	}//end casesDefaultViews()
}//end class
