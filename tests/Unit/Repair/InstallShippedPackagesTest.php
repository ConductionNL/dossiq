<?php

/**
 * InstallShippedPackages imports the register again after it installs a package.
 *
 * 🔴 LIVE DEFECT (Zuiddrecht demo, 14 Oct): the register import runs before
 * this step, so the shipped Woo case type, which names the flow the
 * `woo-verzoek` package writes, was refused on every upgraded instance.
 *
 * 🔴 LIVE DEFECT (0.4.47 to 0.4.72, 28 Nov): that second import rewrote the
 * case schema's authorization after the handling team rules were put back, so
 * a `behandelaars` member listed no Woo request until a case type was saved.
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
use OCA\Dossiq\Repair\InstallShippedPackages;
use OCA\Dossiq\Service\CaseDefinition\PackageInstaller;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The repair step and the second import.
 */
class InstallShippedPackagesTest extends TestCase {

	/**
	 * The step over an installer answering these outcomes and a settings service answering this import.
	 *
	 * @param array<int, array<string, mixed>> $outcomes The installer's outcomes.
	 * @param array<string, mixed>             $import   What loadConfiguration answers.
	 * @param int                              $imports  How often the import must run.
	 *
	 * @return InstallShippedPackages The step.
	 */
	private function step(array $outcomes, array $import, int $imports): InstallShippedPackages {
		$installer = $this->createMock(originalClassName: PackageInstaller::class);
		$installer->method('reloadInstalled')->willReturn($outcomes);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->expects($this->exactly(count: $imports))->method('loadConfiguration')->with(false)->willReturn($import);

		return new InstallShippedPackages(installer: $installer, settings: $settings, fieldRoles: $this->fieldRoles(), teamAccess: $this->teamAccess());
	}//end step()

	/**
	 * A field role projector that re-applies nothing.
	 *
	 * @return CaseFieldRoleProjectorInterface The projector.
	 */
	private function fieldRoles(): CaseFieldRoleProjectorInterface {
		$projector = $this->createMock(originalClassName: CaseFieldRoleProjectorInterface::class);
		$projector->method('reapply')->willReturn(false);

		return $projector;
	}//end fieldRoles()

	/**
	 * A team access projector that re-applies nothing.
	 *
	 * @return CaseTeamAccessProjectorInterface The projector.
	 */
	private function teamAccess(): CaseTeamAccessProjectorInterface {
		$projector = $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class);
		$projector->method('reapply')->willReturn(false);

		return $projector;
	}//end teamAccess()

	/**
	 * The step with projectors that expect this many re-applies, after an import answering this.
	 *
	 * @param string               $status   The installer's one outcome status.
	 * @param array<string, mixed> $import   What loadConfiguration answers.
	 * @param int                  $reapplies How often each projector must re-apply.
	 *
	 * @return InstallShippedPackages The step.
	 */
	private function stepReapplying(string $status, array $import, int $reapplies): InstallShippedPackages {
		$installer = $this->createMock(originalClassName: PackageInstaller::class);
		$installer->method('reloadInstalled')->willReturn([$this->outcome(status: $status)]);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('loadConfiguration')->willReturn($import);
		$fieldRoles = $this->createMock(originalClassName: CaseFieldRoleProjectorInterface::class);
		$fieldRoles->expects($this->exactly(count: $reapplies))->method('reapply')->willReturn(true);
		$teamAccess = $this->createMock(originalClassName: CaseTeamAccessProjectorInterface::class);
		$teamAccess->expects($this->exactly(count: $reapplies))->method('reapply')->willReturn(true);

		return new InstallShippedPackages(installer: $installer, settings: $settings, fieldRoles: $fieldRoles, teamAccess: $teamAccess);
	}//end stepReapplying()

	/**
	 * An outcome as the installer reports it.
	 *
	 * @param string $status The status.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function outcome(string $status): array {
		return ['status' => $status, 'package' => 'woo-verzoek', 'version' => '1.0.0', 'message' => 'ok'];
	}//end outcome()

	/**
	 * A package installed on this run: the register is imported again, unforced.
	 *
	 * @return void
	 */
	public function testAnInstalledPackageImportsTheRegisterAgain(): void {
		$step = $this->step(
			outcomes: [$this->outcome(status: PackageInstaller::INSTALLED)],
			import: ['success' => true, 'result' => ['failed' => ['objects' => []]]],
			imports: 1
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->never())->method('warning');

		$step->run($output);
	}//end testAnInstalledPackageImportsTheRegisterAgain()

	/**
	 * The upgrade updates every installed package, an on-request one too,
	 * not only the automatic ones.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/repair-updates-installed-packages/specs/case-types/spec.md
	 */
	public function testTheUpgradeUpdatesEveryInstalledPackage(): void {
		$installer = $this->createMock(originalClassName: PackageInstaller::class);
		$installer->expects($this->never())->method('installAutomatic');
		$installer->expects($this->once())->method('reloadInstalled')->willReturn(
			[['status' => PackageInstaller::INSTALLED, 'package' => 'jeugdwet', 'version' => '1.5.0', 'message' => 'ok']]
		);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(null);
		$settings->method('loadConfiguration')->willReturn(['success' => true, 'result' => ['failed' => ['objects' => []]]]);
		$lines = [];
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $line) use (&$lines): void {
				$lines[] = $line;
			}
		);

		$step = new InstallShippedPackages(installer: $installer, settings: $settings, fieldRoles: $this->fieldRoles(), teamAccess: $this->teamAccess());
		$step->run($output);

		$this->assertContains(needle: 'jeugdwet 1.5.0: installed. ok', haystack: $lines);
	}//end testTheUpgradeUpdatesEveryInstalledPackage()

	/**
	 * Every package already current: nothing is imported again.
	 *
	 * @return void
	 */
	public function testCurrentPackagesImportNothing(): void {
		$step = $this->step(outcomes: [$this->outcome(status: PackageInstaller::CURRENT)], import: [], imports: 0);

		$step->run($this->createMock(originalClassName: IOutput::class));
	}//end testCurrentPackagesImportNothing()

	/**
	 * A shipped object the second import still could not write is named.
	 *
	 * @return void
	 */
	public function testAnObjectStillRefusedIsNamed(): void {
		$step = $this->step(
			outcomes: [$this->outcome(status: PackageInstaller::INSTALLED)],
			import: ['success' => true, 'result' => ['failed' => ['objects' => [['slug' => 'woo-verzoek', 'error' => 'refused']]]]],
			imports: 1
		);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains(string: 'woo-verzoek'));

		$step->run($output);
	}//end testAnObjectStillRefusedIsNamed()

	/**
	 * After the second import the handling team rules and the per-role field
	 * rules are written back, and the step says so.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/resident-start-points-have-a-page/specs/case-types/spec.md
	 */
	public function testTheSecondImportPutsTheAccessRulesBack(): void {
		$step = $this->stepReapplying(
			status: PackageInstaller::INSTALLED,
			import: ['success' => true, 'result' => ['failed' => ['objects' => []]]],
			reapplies: 1
		);
		$lines = [];
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $line) use (&$lines): void {
				$lines[] = $line;
			}
		);

		$step->run($output);

		$this->assertContains(needle: 'Dossiq handling team rules written to the case schema after the second import', haystack: $lines);
		$this->assertContains(needle: 'Dossiq per-role field rules re-applied to the case schema after the second import', haystack: $lines);
	}//end testTheSecondImportPutsTheAccessRulesBack()

	/**
	 * A second import that failed may still have rewritten the case schema, so the rules go back then too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/resident-start-points-have-a-page/specs/case-types/spec.md
	 */
	public function testAFailedSecondImportStillPutsTheAccessRulesBack(): void {
		$step = $this->stepReapplying(status: PackageInstaller::INSTALLED, import: ['success' => false, 'message' => 'refused'], reapplies: 1);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains(string: 'refused'));

		$step->run($output);
	}//end testAFailedSecondImportStillPutsTheAccessRulesBack()

	/**
	 * Every package current: no import, so nothing to put back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/resident-start-points-have-a-page/specs/case-types/spec.md
	 */
	public function testNoSecondImportReappliesNothing(): void {
		$step = $this->stepReapplying(status: PackageInstaller::CURRENT, import: [], reapplies: 0);

		$step->run($this->createMock(originalClassName: IOutput::class));
	}//end testNoSecondImportReappliesNothing()
}//end class
