<?php

/**
 * Structural guard: dossiq's occ commands load without OpenRegister.
 *
 * occ builds every `<command>` of appinfo/info.xml through the DI container on
 * every run, so each command class, and every dossiq class its constructor asks
 * for (and theirs, all the way down), is autoloaded. When one of them extends,
 * implements or uses an OpenRegister type and OpenRegister is disabled, the
 * autoload fails: every occ run prints 'Interface ... not found' and dossiq's
 * remaining commands are not registered (found live 11 Dec 2026:
 * RetiredAskSteps took OrganisationRolePrincipalResolver, which implements
 * OpenRegister's IPrincipalResolver).
 *
 * A constructor parameter typed with an OpenRegister class is allowed when it
 * has a default (the container then passes the default); one without a default
 * cannot be built and counts as an offender too.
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
 * No class an occ command's constructor reaches inherits an OpenRegister type.
 */
class CommandsLoadWithoutOpenRegisterTest extends TestCase {

	private const OR_PREFIX = 'OCA\\OpenRegister\\';

	private const OWN_PREFIX = 'OCA\\Dossiq\\';

	/**
	 * Walks the constructor graph of every registered command.
	 *
	 * @return void
	 */
	public function testNoCommandReachesAnOpenRegisterType(): void {
		$root = __DIR__.'/../../..';
		$info = (string) file_get_contents($root.'/appinfo/info.xml');
		preg_match_all('#<command>\s*([\\\\\w]+)\s*</command>#', $info, $commands);
		$this->assertNotEmpty(actual: $commands[1]);

		$implementors = $this->implementors(root: $root);
		$offenders = [];
		$seen = [];
		$queue = $commands[1];
		while ($queue !== []) {
			$class = ltrim((string) array_shift($queue), '\\');
			if (isset($seen[$class]) === true || str_starts_with($class, self::OWN_PREFIX) === false) {
				continue;
			}

			$seen[$class] = true;
			$file = $root.'/lib/'.str_replace('\\', '/', substr($class, strlen(self::OWN_PREFIX))).'.php';
			if (is_file($file) === false) {
				continue;
			}

			$source = (string) file_get_contents($file);
			if (preg_match('/^interface\s+\w+/m', $source) === 1) {
				// The container builds an interface from its alias; follow every class that implements it.
				array_push($queue, ...($implementors[$class] ?? []));
				continue;
			}

			$imports = $this->imports(source: $source);
			foreach ($this->classLevelTypes(source: $source, imports: $imports) as $type) {
				if (str_starts_with($type, self::OR_PREFIX) === true) {
					$offenders[] = $class.' -> '.$type;
				}
			}

			foreach ($this->constructorTypes(source: $source, imports: $imports) as [$type, $hasDefault]) {
				if (str_starts_with($type, self::OR_PREFIX) === true) {
					if ($hasDefault === false) {
						$offenders[] = $class.' needs '.$type;
					}

					continue;
				}

				$queue[] = $type;
			}
		}//end while

		$this->assertSame(
			expected: [],
			actual: $offenders,
			message: 'While OpenRegister is disabled these break every occ run and drop dossiq\'s commands; '
				.'move the logic the command needs into a class that implements nothing of OpenRegister.'
		);
	}//end testNoCommandReachesAnOpenRegisterType()

	/**
	 * Every dossiq interface with the dossiq classes that implement it.
	 *
	 * @param string $root The app's root folder.
	 *
	 * @return array<string, string[]>
	 */
	private function implementors(string $root): array {
		$index = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (preg_match('/^(?:abstract\s+|final\s+|readonly\s+)*class\s+(\w+)/m', $source, $name) !== 1) {
				continue;
			}

			$imports = $this->imports(source: $source);
			$class = $this->resolve(name: $name[1], imports: $imports);
			foreach ($this->classLevelTypes(source: $source, imports: $imports) as $type) {
				$index[$type][] = $class;
			}
		}

		return $index;
	}//end implementors()

	/**
	 * The `use` imports of a file, alias => fully qualified name.
	 *
	 * @param string $source The PHP file.
	 *
	 * @return array<string, string>
	 */
	private function imports(string $source): array {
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

		if (preg_match('/^namespace\s+([\\\\\w]+)\s*;/m', $source, $namespace) === 1) {
			$imports['__namespace'] = $namespace[1];
		}

		return $imports;
	}//end imports()

	/**
	 * A name as written in the file, fully qualified without the leading backslash.
	 *
	 * @param string                $name    The name.
	 * @param array<string, string> $imports The file's imports.
	 *
	 * @return string
	 */
	private function resolve(string $name, array $imports): string {
		if ($name[0] === '\\') {
			return ltrim($name, '\\');
		}

		$head = explode('\\', $name)[0];
		if (isset($imports[$head]) === true) {
			return $imports[$head].substr($name, strlen($head));
		}

		return ($imports['__namespace'] ?? '').'\\'.$name;
	}//end resolve()

	/**
	 * The parent, interfaces and traits a class declaration names.
	 *
	 * @param string                $source  The PHP file.
	 * @param array<string, string> $imports The file's imports.
	 *
	 * @return string[]
	 */
	private function classLevelTypes(string $source, array $imports): array {
		$names = [];
		if (preg_match('/^(?:abstract\s+|final\s+|readonly\s+)*class\s+\w+(?:\s+extends\s+([\\\\\w]+))?(?:\s+implements\s+([^{]+))?\s*\{/m', $source, $decl) === 1) {
			if (($decl[1] ?? '') !== '') {
				$names[] = $decl[1];
			}

			foreach (explode(',', $decl[2] ?? '') as $interface) {
				if (trim($interface) !== '') {
					$names[] = trim($interface);
				}
			}
		}

		$start = strpos($source, "\nclass ");
		if ($start === false) {
			$start = (int) strpos($source, 'class ');
		}

		$body = substr($source, (int) strpos($source, '{', $start));
		if (preg_match_all('/^\tuse\s+([^;]+);/m', $body, $traits) > 0) {
			foreach ($traits[1] as $list) {
				foreach (explode(',', $list) as $trait) {
					$names[] = trim($trait);
				}
			}
		}

		return array_map(fn (string $name): string => $this->resolve(name: $name, imports: $imports), $names);
	}//end classLevelTypes()

	/**
	 * The class types of the constructor's parameters, each with whether it has a default.
	 *
	 * @param string                $source  The PHP file.
	 * @param array<string, string> $imports The file's imports.
	 *
	 * @return array<int, array{0: string, 1: bool}>
	 */
	private function constructorTypes(string $source, array $imports): array {
		if (preg_match('/function\s+__construct\s*\((.*?)\)\s*\{/s', $source, $ctor) !== 1) {
			return [];
		}

		$types = [];
		$pattern = '/([?\\\\\w|]+)\s+(?:&\s*)?(?:\.\.\.)?\$\w+(\s*=)?/';
		if (preg_match_all($pattern, (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $ctor[1]), $params, PREG_SET_ORDER) > 0) {
			foreach ($params as $param) {
				$hasDefault = ($param[2] ?? '') !== '';
				foreach (explode('|', ltrim($param[1], '?')) as $type) {
					if ($type === '' || ctype_lower($type[0]) === true) {
						continue;
					}

					$types[] = [$this->resolve(name: $type, imports: $imports), $hasDefault];
				}
			}
		}

		return $types;
	}//end constructorTypes()
}//end class
