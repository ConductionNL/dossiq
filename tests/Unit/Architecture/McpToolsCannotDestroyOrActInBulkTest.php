<?php

/**
 * The curated MCP tools never delete and never take a list of cases.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads every `#[McpTool]` method under `lib/` and checks the limits the
 * mcp-integration spec sets on what an agent may do.
 *
 * @spec openspec/specs/mcp-integration/spec.md
 */
final class McpToolsCannotDestroyOrActInBulkTest extends TestCase {

	/**
	 * Every curated tool as [name, scope, parameter list, file].
	 *
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private static function tools(): array {
		$root  = dirname(__DIR__, 3) . '/lib';
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			preg_match_all('/#\[McpTool\((.*?)\)\]\s*public function (\w+)\(([^)]*)\)/s', $source, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				preg_match("/name: '(\w+)'/", $match[1], $name);
				preg_match("/scope: '(\w+)'/", $match[1], $scope);
				$found[] = [($name[1] ?? $match[2]), ($scope[1] ?? ''), $match[3], $file->getFilename()];
			}
		}

		return $found;
	}//end tools()

	/**
	 * No tool is named for destroying anything and none declares the delete scope.
	 *
	 * @spec openspec/specs/mcp-integration/spec.md
	 *
	 * @return void
	 */
	public function testNoToolDestroysACaseDecisionOrDocument(): void {
		$tools = self::tools();
		self::assertGreaterThan(expected: 10, actual: count($tools));

		$destructive = [];
		foreach ($tools as [$name, $scope]) {
			if (preg_match('/^(delete|remove|destroy|purge|erase|archive)/i', $name) === 1 || $scope === 'delete') {
				$destructive[] = $name;
			}
		}

		self::assertSame(expected: [], actual: $destructive);
	}//end testNoToolDestroysACaseDecisionOrDocument()

	/**
	 * No tool takes a list of case, task or deadline ids for one invocation.
	 *
	 * @spec openspec/specs/mcp-integration/spec.md
	 *
	 * @return void
	 */
	public function testNoToolActsOnAListOfIds(): void {
		$bulk = [];
		foreach (self::tools() as [$name, , $parameters]) {
			if (preg_match('/array\s+\$\w*(ids|cases|caseIds)\b/i', $parameters) === 1) {
				$bulk[] = $name;
			}
		}

		self::assertSame(expected: [], actual: $bulk);

		$tools = array_column(self::tools(), 2, 0);
		self::assertStringStartsWith(prefix: 'string $caseId', string: $tools['transitionCase']);
		self::assertStringStartsWith(prefix: 'string $caseId', string: $tools['reassignCase']);
	}//end testNoToolActsOnAListOfIds()

	/**
	 * The case tools move a case through the transition service and write no object themselves.
	 *
	 * @spec openspec/specs/mcp-integration/spec.md
	 *
	 * @return void
	 */
	public function testNoToolWritesACaseStatusOutsideItsService(): void {
		$names = array_column(self::tools(), 0);
		self::assertContains(needle: 'transitionCase', haystack: $names);
		$writers = array_values(array_filter($names, static fn (string $name): bool => preg_match('/^(set|update|write)(Case)?Status/i', $name) === 1));
		self::assertSame(expected: [], actual: $writers);

		$source = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Service/Mcp/CaseTools.php');
		self::assertStringContainsString(needle: 'CaseStatusMoves', haystack: $source);
		self::assertStringNotContainsString(needle: 'saveObject', haystack: $source);
	}//end testNoToolWritesACaseStatusOutsideItsService()

	/**
	 * Dossiq ships no hand-written tool provider that would shadow the derived tools.
	 *
	 * @spec openspec/specs/mcp-integration/spec.md
	 *
	 * @return void
	 */
	public function testNoHandWrittenToolProviderExists(): void {
		$hits  = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && preg_match('/implements[^{]*IMcpToolProvider/', (string)file_get_contents($file->getPathname())) === 1) {
				$hits[] = $file->getFilename();
			}
		}

		self::assertSame(expected: [], actual: $hits);
	}//end testNoHandWrittenToolProviderExists()
}//end class
