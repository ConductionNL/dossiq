<?php

/**
 * Shipped sets know the version of the sets the app ships and of any package a directory holds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\CaseDefinition\PackageDirectory;
use OCA\Dossiq\Service\Starter\InstalledSetVersions;
use OCA\Dossiq\Service\Starter\ShippedSets;
use PHPUnit\Framework\TestCase;

class ShippedSetsTest extends TestCase {

	private function sets(?array $package, bool $withDirectory = true): ShippedSets {
		if ($withDirectory === false) {
			return new ShippedSets();
		}
		$directory = $this->createMock(PackageDirectory::class);
		$directory->method('read')->willReturn($package);

		return new ShippedSets($directory);
	}

	private function packageWithVersion(string $version): array {
		return ['files' => [PackageDirectory::MANIFEST => json_encode(['version' => $version])]];
	}

	public function testAShippedSetHasItsFixedVersion(): void {
		$sets = $this->sets(null);

		$this->assertSame('1.0.0', $sets->versionOf(ShippedSets::VTH));
		$this->assertSame('1.0.0', $sets->versionOf(ShippedSets::MUNICIPAL_ROLES));
	}

	public function testAPackageTakesItsVersionFromItsManifest(): void {
		$this->assertSame('2.4.1', $this->sets($this->packageWithVersion('2.4.1'))->versionOf('wmo'));
	}

	public function testAnUnknownPackageOrNoDirectoryGivesNoVersion(): void {
		$this->assertSame('', $this->sets(null)->versionOf('wmo'));
		$this->assertSame('', $this->sets(null, false)->versionOf('wmo'));
	}

	public function testAManifestWithoutAPlainVersionGivesNoVersion(): void {
		$this->assertSame('', $this->sets($this->packageWithVersion('2.4'))->versionOf('wmo'));
		$this->assertSame('', $this->sets($this->packageWithVersion('v2.4.1'))->versionOf('wmo'));
		$this->assertSame('', $this->sets(['files' => [PackageDirectory::MANIFEST => 'not json']])->versionOf('wmo'));
		$this->assertSame('', $this->sets(['files' => []])->versionOf('wmo'));
	}

	public function testTheInstalledVersionsAreCreatedOnceAndReused(): void {
		$given = $this->createMock(InstalledSetVersions::class);

		$this->assertSame($given, (new ShippedSets(null, $given))->installed());
		$sets = new ShippedSets();
		$this->assertSame($sets->installed(), $sets->installed());
	}
}
