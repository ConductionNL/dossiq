<?php

/**
 * Structural guard: the navigation and the route table keep two retired surfaces gone.
 *
 * Remedy, advice and subsidy cases are case types on the Cases index, so the
 * menu carries no group or item of their own for them. Processing-log entries
 * belong to OpenRegister's VNG Logging Verwerkingen API, so dossiq's route
 * table carries no endpoint that writes or reads them, and the admin page
 * points audit tooling at OpenRegister instead.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 *
 * @spec openspec/specs/case-type-navigation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads the effective manifest menu and the route table.
 *
 * @spec openspec/specs/case-type-navigation/spec.md
 */
class RetiredMenuAndLogSurfacesTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string The absolute path of the repository root.
	 */
	private function root(): string {
		return dirname(path: __DIR__, levels: 3);
	}//end root()

	/**
	 * Collect every menu label, children included, from the base manifest and every fragment.
	 *
	 * @return string[] The labels, lower-cased.
	 */
	private function menuLabels(): array {
		$files = array_merge(
			[$this->root() . '/src/manifest.json'],
			(array)glob(pattern: $this->root() . '/src/manifest.d/*.json')
		);

		$labels = [];
		$walk = static function (array $items) use (&$walk, &$labels): void {
			foreach ($items as $item) {
				$labels[] = strtolower(string: (string)($item['label'] ?? ''));
				$walk($item['children'] ?? []);
			}
		};

		foreach ($files as $file) {
			$decoded = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
			$walk($decoded['menu'] ?? []);
		}

		return $labels;
	}//end menuLabels()

	/**
	 * No menu group or item exists for objections, appeals, subsidies, decisions or committee advice.
	 *
	 * @spec openspec/specs/case-type-navigation/spec.md
	 *
	 * @return void
	 */
	public function testNoDedicatedObjectionAppealOrSubsidyMenuEntryExists(): void {
		$labels = $this->menuLabels();
		self::assertNotEmpty(actual: $labels, message: 'the menu was read as empty, so the check below proves nothing');

		foreach (['objections & appeals', 'objections and appeals', 'subsidies', 'objection decisions', 'committee advice'] as $retired) {
			self::assertNotContains(needle: $retired, haystack: $labels, message: 'the menu carries a retired entry: ' . $retired);
		}
	}//end testNoDedicatedObjectionAppealOrSubsidyMenuEntryExists()

	/**
	 * The route table has no endpoint that creates, queries, updates or deletes processing-log entries.
	 *
	 * @spec openspec/specs/avg-verwerkingenlogging/spec.md
	 *
	 * @return void
	 */
	public function testNoRouteTouchesProcessingLogEntries(): void {
		$routes = (string)file_get_contents(filename: $this->root() . '/appinfo/routes.php');
		self::assertStringContainsString(needle: "'verb' => 'GET'", haystack: $routes, message: 'the route table was read as empty');

		self::assertDoesNotMatchRegularExpression(
			pattern: '/[\'"]url[\'"]\s*=>\s*[\'"][^\'"]*(processing-?logs?|verwerkingen-?log|processinglogging|logverwerking)/i',
			string: $routes
		);
		self::assertDoesNotMatchRegularExpression(
			pattern: '/[\'"]name[\'"]\s*=>\s*[\'"](processingLog|verwerkingenLog|verwerkingenlogging)\w*#/i',
			string: $routes
		);

		$docs = (string)file_get_contents(filename: $this->root() . '/docs/admin/verwerkingenlogging.md');
		self::assertStringContainsString(needle: "OpenRegister's** API", haystack: $docs);
		self::assertStringContainsString(needle: "scoped to dossiq's register", haystack: $docs);
	}//end testNoRouteTouchesProcessingLogEntries()
}//end class
