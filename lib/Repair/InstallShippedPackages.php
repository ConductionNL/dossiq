<?php

/**
 * Dossiq repair step: install the shipped case definition packages.
 *
 * Installs every package under `lib/Settings/packages/` whose manifest says
 * it installs on every instance. A package already at its version here is
 * left alone, so the step is safe to run on every upgrade.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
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
 *
 * @spec openspec/changes/case-definition-packages/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\PackageInstallerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Installs the shipped packages that install on every instance.
 *
 * @spec openspec/changes/case-definition-packages/specs/case-types/spec.md
 */
class InstallShippedPackages implements IRepairStep {

	use RunsUnderSystemIdentity;

	/**
	 * Constructor.
	 *
	 * @param PackageInstallerInterface $installer The package installer.
	 * @param SettingsServiceInterface  $settings  Resolves the OpenRegister object service.
	 * @param CaseFieldRoleProjectorInterface  $fieldRoles Puts the per-role field rules back after the second import.
	 * @param CaseTeamAccessProjectorInterface $teamAccess Puts the handling team rules back after the second import.
	 */
	public function __construct(
		private readonly PackageInstallerInterface $installer,
		private readonly SettingsServiceInterface $settings,
		private readonly CaseFieldRoleProjectorInterface $fieldRoles,
		private readonly CaseTeamAccessProjectorInterface $teamAccess,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/case-definition-packages/specs/case-types/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Install the shipped case definition packages for Dossiq';
	}//end getName()

	/**
	 * Install every automatic package and update every package already
	 * installed here, whatever its install mode, and say what became of each.
	 *
	 * Runs on install AND on every upgrade (post-migration). The ledger makes
	 * it idempotent: a package at the version and files already recorded is
	 * `current` and writes nothing, and a package added, raised or changed in
	 * a new app version is installed, keeping every row edited here. An
	 * on-request package nobody installed is left alone.
	 *
	 * A refused or failed package is a warning, not an abort: one package
	 * this instance cannot take must not stop the upgrade of everything else,
	 * and the warning names the package and the reason.
	 *
	 * When a package was installed, the register configuration is imported
	 * again. The register import runs earlier in the upgrade (InitializeSettings),
	 * before this step, so a shipped seed that names a row a package writes (the
	 * Woo case type naming its flow) was refused there. OpenRegister does not
	 * remember an import a listener refused part of, so this second, unforced
	 * import writes that seed now, and is a cheap no-op otherwise.
	 *
	 * 🔴 THAT IMPORT REWRITES THE CASE SCHEMA'S AUTHORIZATION FROM THE REGISTER
	 * JSON, after InitializeSettings has put the handling team rules back. Without
	 * re-applying them here every handling team stops seeing its cases on every
	 * upgrade that installs a package, until somebody saves a case type (live,
	 * 28 Nov: a `behandelaars` member listed no Woo request after 0.4.47 to
	 * 0.4.72). So both projectors run again after it, as after the first import.
	 *
	 * @param IOutput $output Where the step reports.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 * @spec openspec/changes/repair-updates-installed-packages/specs/case-types/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$outcomes = $this->reloadInstalledPackages();

		if ($outcomes === []) {
			$output->info('No shipped package installs automatically or is installed here.');
			return;
		}

		foreach ($outcomes as $outcome) {
			$this->reportOutcome(output: $output, outcome: $outcome);
		}

		if (in_array(PackageInstallerInterface::INSTALLED, array_column($outcomes, 'status'), true) === true) {
			$this->importRegisterAgain(output: $output);
		}
	}//end run()

	/**
	 * Reload the installed shipped packages under the system identity.
	 *
	 * @return array<int, array<string, mixed>> One outcome per package.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function reloadInstalledPackages(): array {
		// Under a system identity: an upgrade has no session, and OpenRegister
		// refuses `create` for 'Anonymous'.
		$outcomes = [];
		$this->withSystemIdentity(
			objectService: $this->settings->getObjectService(),
			work: function () use (&$outcomes): void {
				$outcomes = $this->installer->reloadInstalled();
			}
		);

		return $outcomes;
	}//end reloadInstalledPackages()

	/**
	 * Report one package's outcome: info when it is installed or current, a warning otherwise.
	 *
	 * @param IOutput $output Where the step reports.
	 * @param array<string, mixed> $outcome The package's outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function reportOutcome(IOutput $output, array $outcome): void {
		$line = $this->outcomeLine(outcome: $outcome);

		if ($outcome['status'] === PackageInstallerInterface::INSTALLED || $outcome['status'] === PackageInstallerInterface::CURRENT) {
			$output->info($line);
			return;
		}

		$output->warning($line);
	}//end reportOutcome()

	/**
	 * One package's outcome as a line, with its errors.
	 *
	 * @param array<string, mixed> $outcome The package's outcome.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function outcomeLine(array $outcome): string {
		$line = $outcome['package'] . ' ' . $outcome['version'] . ': ' . $outcome['status'] . '. ' . $outcome['message'];
		foreach ((array)($outcome['errors'] ?? []) as $error) {
			$line .= ' ' . $error;
		}

		return $line;
	}//end outcomeLine()

	/**
	 * Import the register configuration again, unforced, under the system identity.
	 *
	 * @param IOutput $output Where the step reports.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	private function importRegisterAgain(IOutput $output): void {
		$result = [];
		$this->withSystemIdentity(
			objectService: $this->settings->getObjectService(),
			work: function () use (&$result): void {
				$result = $this->settings->loadConfiguration(force: false);
			}
		);

		$this->reapplyAccessRules(output: $output);

		if (($result['success'] ?? false) !== true) {
			$output->warning('The register configuration could not be imported again: ' . (string)($result['message'] ?? ''));
			return;
		}

		$failed = (array)($result['result']['failed']['objects'] ?? []);
		if ($failed === []) {
			$output->info('Imported the register configuration again after installing packages.');
			return;
		}

		foreach ($failed as $object) {
			$output->warning(
				'Shipped object ' . (string)($object['slug'] ?? '') . ' was still not written: ' . (string)($object['error'] ?? '')
			);
		}
	}//end importRegisterAgain()

	/**
	 * Put the per-role field rules and the handling team rules back after the second import.
	 *
	 * Runs whatever the import answered: a partial import can still have
	 * rewritten the case schema.
	 *
	 * @param IOutput $output Where the step reports.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function reapplyAccessRules(IOutput $output): void {
		if ($this->fieldRoles->reapply() === true) {
			$output->info('Dossiq per-role field rules re-applied to the case schema after the second import');
		}

		if ($this->teamAccess->reapply() === true) {
			$output->info('Dossiq handling team rules written to the case schema after the second import');
		}
	}//end reapplyAccessRules()
}//end class
