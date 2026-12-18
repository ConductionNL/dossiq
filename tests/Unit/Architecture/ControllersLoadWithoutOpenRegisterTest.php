<?php

/**
 * Structural guard: a dossiq controller class loads without OpenRegister.
 *
 * Nextcloud reflects every `lib/Controller/*Controller.php` of every enabled app
 * whenever it loads the route table (Router::getAttributeRoutes), on the login
 * page and every other page. Reflecting a class autoloads its parent class, its
 * interfaces and its traits. When one of those lives in OpenRegister and
 * OpenRegister is disabled, the autoload fails and EVERY Nextcloud page answers
 * 500, not only dossiq's (found live 11 Dec 2026: HealthController extended
 * OpenRegister's GenericHealthController).
 *
 * Constructor parameter types, property types and `new` expressions are not
 * loaded by that reflection, so a controller may still take and build
 * OpenRegister classes; it must not inherit from, implement or use one.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * No controller Nextcloud reflects at route load extends, implements or uses an OpenRegister type.
 */
class ControllersLoadWithoutOpenRegisterTest extends TestCase {

	/**
	 * Every class-level dependency of every scanned controller stays outside OpenRegister.
	 *
	 * @return void
	 */
	public function testNoControllerInheritsAnOpenRegisterType(): void {
		$files = glob(__DIR__.'/../../../lib/Controller/*Controller.php');
		$this->assertNotEmpty(actual: $files);

		$offenders = [];
		foreach ($files as $file) {
			foreach ($this->classLevelTypes(source: (string) file_get_contents($file)) as $type) {
				if (str_starts_with(ltrim($type, '\\'), 'OCA\\OpenRegister\\') === true) {
					$offenders[] = basename($file).' -> '.$type;
				}
			}
		}

		$this->assertSame(
			expected: [],
			actual: $offenders,
			message: 'These controllers make every Nextcloud page answer 500 while OpenRegister is disabled; '
				.'hold the OpenRegister type in a property instead of inheriting it.'
		);
	}//end testNoControllerInheritsAnOpenRegisterType()

	/**
	 * The fully qualified parent, interfaces and traits a class declaration names.
	 *
	 * @param string $source The PHP file.
	 *
	 * @return string[]
	 */
	private function classLevelTypes(string $source): array {
		$imports = [];
		if (preg_match_all('/^use\s+([\\\\\w]+)(?:\s+as\s+(\w+))?\s*;/m', $source, $matches, PREG_SET_ORDER) > 0) {
			foreach ($matches as $match) {
				$alias = $match[2] ?? '';
				if ($alias === '') {
					$parts = explode('\\', $match[1]);
					$alias = end($parts);
				}

				$imports[$alias] = $match[1];
			}
		}

		$names = [];
		if (preg_match('/^(?:abstract\s+|final\s+)*class\s+\w+(?:\s+extends\s+([\\\\\w]+))?(?:\s+implements\s+([^{]+))?\s*\{/m', $source, $decl) === 1) {
			if (($decl[1] ?? '') !== '') {
				$names[] = $decl[1];
			}

			foreach (explode(',', $decl[2] ?? '') as $interface) {
				if (trim($interface) !== '') {
					$names[] = trim($interface);
				}
			}
		}

		$body = substr($source, (int) strpos($source, '{', (int) strpos($source, "\nclass ")));
		if (preg_match_all('/^\tuse\s+([^;]+);/m', $body, $traits) > 0) {
			foreach ($traits[1] as $list) {
				foreach (explode(',', $list) as $trait) {
					$names[] = trim($trait);
				}
			}
		}

		$resolved = [];
		foreach ($names as $name) {
			$head = explode('\\', $name)[0];
			if ($name[0] !== '\\' && isset($imports[$head]) === true) {
				$name = $imports[$head].substr($name, strlen($head));
			}

			$resolved[] = $name;
		}

		return $resolved;
	}//end classLevelTypes()
}//end class
