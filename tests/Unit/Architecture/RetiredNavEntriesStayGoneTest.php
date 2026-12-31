<?php

/**
 * Navigation entries and routes that were retired stay out of the manifest, its
 * fragments, the menu layouts and the routes file.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Every `id` and `route` the frontend declares, read from all the files the
 * navigation is built from, so a retired entry cannot come back through a
 * fragment or a layout file either.
 */
class RetiredNavEntriesStayGoneTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private static function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * The files the navigation is built from: base manifest, fragments, menu layouts.
	 *
	 * @return list<string>
	 */
	private static function files(): array {
		return array_merge(
			[self::root() . '/src/manifest.json'],
			(glob(self::root() . '/src/manifest.d/*.json') ?: []),
			(glob(self::root() . '/src/menu-layout*.json') ?: [])
		);
	}//end files()

	/**
	 * Every value under the given key, anywhere in those files.
	 *
	 * @param string $key The key, `id` or `route`.
	 *
	 * @return list<string>
	 */
	private static function values(string $key): array {
		$found = [];
		foreach (self::files() as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			self::assertIsArray($decoded, $file . ' is not JSON');
			array_walk_recursive(
				$decoded,
				static function (mixed $value, int|string $name) use ($key, &$found): void {
					if ($name === $key && is_string($value) === true) {
						$found[] = $value;
					}
				}
			);
		}

		return $found;
	}//end values()

	/**
	 * Which of the given ids are still declared.
	 *
	 * @param list<string> $retired The retired ids.
	 *
	 * @return list<string>
	 */
	private static function declared(array $retired): array {
		return array_values(array_intersect($retired, self::values(key: 'id')));
	}//end declared()

	/**
	 * The scan reads real entries, so an empty answer below means something.
	 *
	 * @return void
	 */
	public function testTheScanReadsTheNavigation(): void {
		$this->assertGreaterThanOrEqual(3, count(self::files()));
		$this->assertContains('CaseTypes', self::values(key: 'id'));
		$this->assertContains('/settings/case-types', self::values(key: 'route'));
	}//end testTheScanReadsTheNavigation()

	/**
	 * The retired portal pages and their group are not in the navigation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testTheRetiredPortalEntriesAreGone(): void {
		$this->assertSame([], self::declared(retired: ['LeverancierDashboard', 'MyCases', 'MijnNotificaties', 'Inspecties', 'PortaalGroup']));
		$this->assertNotContains('/inspecties', self::values(key: 'route'));
	}//end testTheRetiredPortalEntriesAreGone()

	/**
	 * No status history menu entry or page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public function testTheStatusHistoryMenuIsGone(): void {
		$this->assertSame([], self::declared(retired: ['StatusRecordsMenu', 'StatusRecords']));
	}//end testTheStatusHistoryMenuIsGone()

	/**
	 * No proposals, advice or agenda entry and no besluitvorming group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	public function testTheBesluitvormingEntriesAreGone(): void {
		$this->assertSame([], self::declared(retired: ['Voorstellen', 'Advice', 'BesluitvormingAgenda', 'BesluitvormingGroup']));
	}//end testTheBesluitvormingEntriesAreGone()

	/**
	 * No committee page, menu entry or removals entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objections-appeals-nav-group/spec.md
	 */
	public function testTheCommitteePagesAreGone(): void {
		$routes = array_filter(self::values(key: 'route'), static fn (string $route): bool => str_starts_with($route, '/settings/bezwaar-committees'));
		$this->assertSame([], array_values($routes));
		$this->assertSame([], self::declared(retired: ['BezwaarCommittees', 'BezwaarCommitteeDetail', 'BezwaarCommitteesMenu']));

		$removals = [];
		foreach (self::files() as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			foreach ((array)($decoded['removals'] ?? []) as $removal) {
				$removals[] = (string)$removal;
			}
		}

		$this->assertSame([], array_values(array_filter($removals, static fn (string $id): bool => stripos($id, 'committee') !== false)));
	}//end testTheCommitteePagesAreGone()

	/**
	 * The setup wizard no longer carries the register check step.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	public function testTheRegisterCheckStepIsGone(): void {
		$steps = [];
		foreach (self::files() as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			foreach ((array)($decoded['setup']['steps'] ?? []) as $step) {
				$steps[] = (string)($step['id'] ?? '');
			}
		}

		$this->assertContains('welcome', $steps, 'the setup steps were read');
		$this->assertNotContains('register-check', $steps);
	}//end testTheRegisterCheckStepIsGone()

	/**
	 * Moving tasks under My work kept the `/tasks` deep link on the Tasks index page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-management/spec.md
	 */
	public function testTheTasksDeepLinkStillResolves(): void {
		$manifest = json_decode((string)file_get_contents(self::root() . '/src/manifest.json'), true);
		$tasks    = array_values(array_filter((array)($manifest['pages'] ?? []), static fn (mixed $page): bool => is_array($page) === true && ($page['route'] ?? '') === '/tasks'));

		$this->assertCount(1, $tasks);
		$this->assertSame('Tasks', $tasks[0]['id']);
		$this->assertSame('index', $tasks[0]['type']);
		$this->assertArrayNotHasKey('redirect', $tasks[0]);
	}//end testTheTasksDeepLinkStillResolves()

	/**
	 * Retiring the Advice nav entry kept `/advice/{id}`, the detail page links and notifications open.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 */
	public function testTheAdviceDeepLinkStillOpensTheAdviceRequestDetail(): void {
		$manifest = json_decode((string)file_get_contents(self::root() . '/src/manifest.json'), true);
		$advice   = array_values(array_filter((array)($manifest['pages'] ?? []), static fn (mixed $page): bool => is_array($page) === true && ($page['route'] ?? '') === '/advice/:id'));

		$this->assertCount(1, $advice);
		$this->assertSame('detail', $advice[0]['type']);
		$this->assertSame('adviceRequestRecord', $advice[0]['config']['schema']);
		$this->assertArrayNotHasKey('redirect', $advice[0]);
	}//end testTheAdviceDeepLinkStillOpensTheAdviceRequestDetail()

	/**
	 * The routes file registers no ORI feed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-removal/spec.md
	 */
	public function testTheOriFeedRoutesAreGone(): void {
		$routes = require self::root() . '/appinfo/routes.php';
		$urls   = [];
		array_walk_recursive(
			$routes,
			static function (mixed $value, int|string $name) use (&$urls): void {
				if ($name === 'url' && is_string($value) === true) {
					$urls[] = $value;
				}
			}
		);

		$this->assertGreaterThan(100, count($urls), 'the routes file was read');
		$this->assertSame([], array_values(array_filter($urls, static fn (string $url): bool => str_contains($url, '/feed/ori/'))));
	}//end testTheOriFeedRoutesAreGone()
}//end class
