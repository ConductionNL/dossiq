<?php

/**
 * InstallShippedPackages reporting tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\PackageInstallerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\InstallShippedPackages;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity::class)]
#[CoversClass(\OCA\Dossiq\Repair\InstallShippedPackages::class)]
class InstallShippedPackagesCoverageTest extends TestCase {

	/**
	 * The step over an installer answering the given outcomes.
	 *
	 * @param array<int, array<string, mixed>> $outcomes The outcomes.
	 *
	 * @return InstallShippedPackages The step.
	 */
	private function step(array $outcomes): InstallShippedPackages {
		$installer = $this->createMock(originalClassName: PackageInstallerInterface::class);
		$installer->method('reloadInstalled')->willReturn($outcomes);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->expects($this->never())->method('loadConfiguration');

		return new InstallShippedPackages(
			installer: $installer,
			settings: $settings,
			fieldRoles: $this->createMock(originalClassName: CaseFieldRoleProjectorInterface::class),
			teamAccess: $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class),
		);
	}//end step()

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame(expected: 'Install the shipped case definition packages for Dossiq', actual: $this->step(outcomes: [])->getName());
	}//end testName()

	/**
	 * With nothing to install the step says so.
	 *
	 * @return void
	 */
	public function testNothingToInstall(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('No shipped package installs automatically or is installed here.');
		$output->expects($this->never())->method('warning');

		$this->step(outcomes: [])->run(output: $output);
	}//end testNothingToInstall()

	/**
	 * A refused package is a warning naming each error, and the register is not imported again.
	 *
	 * @return void
	 */
	public function testRefusedPackageIsWarnedWithItsErrors(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')
			->with('wmo 1.2.0: refused. The package is invalid. missing schema bad field');

		$this->step(
			outcomes: [[
				'package' => 'wmo',
				'version' => '1.2.0',
				'status' => PackageInstallerInterface::REFUSED,
				'message' => 'The package is invalid.',
				'errors' => ['missing schema', 'bad field'],
			]]
		)->run(output: $output);
	}//end testRefusedPackageIsWarnedWithItsErrors()
}//end class
