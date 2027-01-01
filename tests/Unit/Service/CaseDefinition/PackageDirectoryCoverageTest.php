<?php

/**
 * PackageDirectory root tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\PackageDirectory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The directory reads the shipped packages by default, another root when given one.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\PackageDirectory::class)]
class PackageDirectoryCoverageTest extends TestCase {

	/**
	 * Without a root the shipped packages directory is read.
	 *
	 * @return void
	 */
	public function testTheDefaultRootIsTheShippedPackages(): void {
		$root = (new PackageDirectory())->root();

		$this->assertStringEndsWith(suffix: '/lib/Settings/packages', string: $root);
		$this->assertDirectoryExists(directory: $root);
	}//end testTheDefaultRootIsTheShippedPackages()

	/**
	 * A root given later replaces the old one, without its trailing slash, and the original is untouched.
	 *
	 * @return void
	 */
	public function testWithRootGivesAnotherDirectory(): void {
		$original = new PackageDirectory(root: '/srv/one');
		$other = $original->withRoot(root: '/srv/two/');

		$this->assertNotSame(expected: $original, actual: $other);
		$this->assertSame(expected: '/srv/two', actual: $other->root());
		$this->assertSame(expected: '/srv/one', actual: $original->root());
	}//end testWithRootGivesAnotherDirectory()

	/**
	 * A root that is not a directory holds no packages.
	 *
	 * @return void
	 */
	public function testAMissingRootHoldsNoPackages(): void {
		$this->assertSame(expected: [], actual: (new PackageDirectory(root: __DIR__ . '/does-not-exist'))->ids());
	}//end testAMissingRootHoldsNoPackages()
}//end class
