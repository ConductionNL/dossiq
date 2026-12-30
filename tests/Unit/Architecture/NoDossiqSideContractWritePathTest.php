<?php

/**
 * Structural guard: a contract is saved through OpenRegister's generic API.
 *
 * The scenario says the save succeeds "with no dossiq-side controller in the
 * call path". That is a property of the source tree, so it is proven by a
 * search that runs on every build.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Dossiq declares no contract create or update path of its own.
 */
#[CoversNothing]
class NoDossiqSideContractWritePathTest extends TestCase {
	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * No contract controller, service, lifecycle class or mapper stores a contract, and the only contract route asks for a decision.
	 *
	 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md#scenario-a-contract-is-created-via-ors-generic-api
	 *
	 * @return void
	 */
	public function testNoDossiqSideContractWritePathExists(): void {
		$files = $this->phpFilesUnderLib();
		self::assertGreaterThan(expected: 100, actual: count($files), message: 'lib/ was not searched.');

		$found = [];
		foreach ($files as $path) {
			$source = (string) file_get_contents($path);
			if (preg_match('/\bclass\s+Contract(Controller|Service|LifecycleService|Mapper|Repository)\b/', $source) === 1) {
				$found[] = $path;
			}
		}

		self::assertSame(expected: [], actual: $found, message: 'A dossiq-side contract write path is back.');

		$routes = (string) file_get_contents(self::ROOT.'/appinfo/routes.php');
		preg_match_all("/\\['name' => '([^']+)',\\s*'url' => '([^']*contract[^']*)'/i", $routes, $matches, PREG_SET_ORDER);
		$contractRoutes = array_map(static fn (array $m): string => $m[1].' '.$m[2], $matches);

		self::assertSame(
			expected: ['contractDecision#request /api/contracts/{id}/decision-request'],
			actual: $contractRoutes,
			message: 'A route other than the decision request handles contracts.'
		);
	}//end testNoDossiqSideContractWritePathExists()

	/**
	 * Every PHP file under lib/.
	 *
	 * @return array<int, string>
	 */
	private function phpFilesUnderLib(): array {
		$files    = [];
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(self::ROOT.'/lib', RecursiveDirectoryIterator::SKIP_DOTS)
		);
		foreach ($iterator as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}//end phpFilesUnderLib()
}//end class
