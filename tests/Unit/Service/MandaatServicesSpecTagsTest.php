<?php

/**
 * The mandate-matrix services link back to the spec they implement.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ConflictOfInterestService;
use OCA\Dossiq\Service\Mandaat\MandaatCsvParser;
use OCA\Dossiq\Service\Mandaat\MandaatRegistryService;
use OCA\Dossiq\Service\Mandaat\MandaatRepository;
use OCA\Dossiq\Service\MandaatCheckService;
use OCA\Dossiq\Service\MandaatImportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Every mandate-matrix service file carries a file-level `@spec` naming the
 * mandaat-matrix spec or one of its changes, and every public method links to
 * the spec through its own `@spec` tag, pointing at a file that exists.
 *
 * Constructors are left out: they wire dependencies and implement no
 * requirement, so there is nothing for them to link to.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
class MandaatServicesSpecTagsTest extends TestCase {

	/**
	 * The mandate-matrix service classes.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function services(): array {
		return [
			'MandaatCheckService'       => [MandaatCheckService::class],
			'ConflictOfInterestService' => [ConflictOfInterestService::class],
			'MandaatImportService'      => [MandaatImportService::class],
			'MandaatCsvParser'          => [MandaatCsvParser::class],
			'MandaatRegistryService'    => [MandaatRegistryService::class],
			'MandaatRepository'         => [MandaatRepository::class],
		];
	}//end services()

	/**
	 * The `@spec` targets in a docblock, without their `#anchor`.
	 *
	 * @param string $docblock The docblock text.
	 *
	 * @return list<string>
	 */
	private static function specTargets(string $docblock): array {
		preg_match_all('/@spec\s+(openspec\/\S+)/', $docblock, $matches);

		return array_map(static fn (string $target): string => explode('#', $target)[0], $matches[1]);
	}//end specTargets()

	/**
	 * Assert that every target names a file in the repository.
	 *
	 * @param list<string> $targets The `@spec` targets.
	 * @param string       $where   Where they were found, for the message.
	 *
	 * @return void
	 */
	private static function assertTargetsExist(array $targets, string $where): void {
		$root = dirname(__DIR__, 3);
		foreach ($targets as $target) {
			self::assertFileExists($root.'/'.$target, $where.' links to '.$target.', which does not exist.');
		}
	}//end assertTargetsExist()

	/**
	 * The file's docblocks, above the class declaration, name the
	 * mandaat-matrix spec or one of its changes.
	 *
	 * @param class-string $class The service class.
	 *
	 * @return void
	 */
	#[DataProvider('services')]
	public function testTheClassCarriesAFileLevelSpec(string $class): void {
		$reflection = new ReflectionClass($class);
		$source     = (string)file_get_contents((string)$reflection->getFileName());
		$header     = substr($source, 0, (int)strpos($source, 'class '.$reflection->getShortName()));
		$targets    = self::specTargets($header);

		self::assertNotSame([], $targets, $class.' has no @spec above its class declaration.');
		self::assertNotSame(
			[],
			array_filter($targets, static fn (string $target): bool => str_contains($target, 'mandaat-matrix')),
			$class.' does not link to the mandaat-matrix spec or one of its changes.'
		);
		self::assertTargetsExist($targets, $class);
	}//end testTheClassCarriesAFileLevelSpec()

	/**
	 * Every public method the class itself declares links to the spec.
	 *
	 * @param class-string $class The service class.
	 *
	 * @return void
	 */
	#[DataProvider('services')]
	public function testEveryPublicMethodLinksToTheSpec(string $class): void {
		$reflection = new ReflectionClass($class);
		$checked    = 0;
		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() !== $class || $method->isConstructor() === true) {
				continue;
			}

			$where   = $class.'::'.$method->getName();
			$targets = self::specTargets((string)$method->getDocComment());
			self::assertNotSame([], $targets, $where.' has no @spec tag.');
			self::assertTargetsExist($targets, $where);
			$checked++;
		}

		self::assertGreaterThan(0, $checked, $class.' declares no public method, so the check above said nothing.');
	}//end testEveryPublicMethodLinksToTheSpec()
}//end class
