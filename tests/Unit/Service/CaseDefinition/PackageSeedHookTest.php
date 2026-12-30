<?php

/**
 * Unit tests for PackageSeedHook: an example set's dossiq fragment installs
 * the packages it names, records only the ones this call installed, and
 * remove leaves the packages.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Kernel\Contracts\ExampleSetSeedHookInterface;
use OCA\Dossiq\Kernel\Contracts\PackageInstallerInterface;
use OCA\Dossiq\Service\CaseDefinition\PackageSeedHook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\PackageSeedHook::class)]
class PackageSeedHookTest extends TestCase {

	public function testItIsTheSeedHookShapeOpenRegisterCalls(): void {
		$hook = new PackageSeedHook(installer: $this->createMock(PackageInstallerInterface::class));

		$this->assertInstanceOf(ExampleSetSeedHookInterface::class, $hook);
	}//end testItIsTheSeedHookShapeOpenRegisterCalls()

	public function testApplyInstallsEveryNamedPackageAndRecordsOnlyTheInstalledOnes(): void {
		$installer = $this->createMock(PackageInstallerInterface::class);
		$installer->expects($this->exactly(2))->method('install')->willReturnCallback(
			static fn (string $id): array => [
				'status'  => ($id === 'lhs-matrix' ? PackageInstallerInterface::CURRENT : PackageInstallerInterface::INSTALLED),
				'package' => $id,
				'version' => '1.0.0',
				'message' => '',
			]
		);

		$result = (new PackageSeedHook(installer: $installer))->apply(seed: 'zuiddrecht-packages', options: ['packages' => ['lhs-matrix', 'besluitvorming']]);

		$this->assertSame(['installed' => ['besluitvorming']], $result);
	}//end testApplyInstallsEveryNamedPackageAndRecordsOnlyTheInstalledOnes()

	public function testARunThatInstallsNothingRecordsNothingAndRemoveLeavesThePackages(): void {
		$installer = $this->createMock(PackageInstallerInterface::class);
		$installer->method('install')->willReturn(['status' => PackageInstallerInterface::CURRENT, 'package' => 'x', 'version' => '1', 'message' => '']);
		$installer->expects($this->never())->method('installOverLocalChanges');
		$hook = new PackageSeedHook(installer: $installer);

		$this->assertSame([], $hook->apply(seed: 'zuiddrecht-packages', options: ['packages' => ['lhs-matrix']]));
		$this->assertSame([], $hook->apply(seed: 'zuiddrecht-packages', options: []));
		$hook->revert(seed: 'zuiddrecht-packages', record: ['installed' => ['besluitvorming']]);
	}//end testARunThatInstallsNothingRecordsNothingAndRemoveLeavesThePackages()
}//end class
