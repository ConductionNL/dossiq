<?php

/**
 * Dossiq Initialize Settings Repair Step
 *
 * Repair step that initializes Dossiq register and schemas on install/upgrade.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dossiq-app-scaffold/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceProjector;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Repair step that initializes Dossiq configuration via ConfigurationService.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class InitializeSettings implements IRepairStep {
	/**
	 * Constructor for InitializeSettings.
	 *
	 * @param SettingsServiceInterface         $settingsService The settings service
	 * @param CaseFieldRoleProjectorInterface  $fieldRoles     Puts the per-role field rules back after an import
	 * @param CaseTeamAccessProjectorInterface $teamAccess     Puts the handling team rules back after an import
	 * @param LoggerInterface         $logger The logger interface
	 * @param DocumentClearanceProjector|null $clearances Puts the tenant's document clearances back after an import
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function __construct(
		private SettingsServiceInterface $settingsService,
		private CaseFieldRoleProjectorInterface $fieldRoles,
		private CaseTeamAccessProjectorInterface $teamAccess,
		private LoggerInterface $logger,
		private ?DocumentClearanceProjector $clearances=null,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getName(): string {
		return 'Initialize Dossiq register and schemas via ConfigurationService';
	}//end getName()

	/**
	 * Run the repair step to initialize Dossiq configuration.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function run(IOutput $output): void {
		$output->info('Initializing Dossiq configuration...');

		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			$output->warning(
				'OpenRegister is not installed or enabled. Skipping auto-configuration.'
			);
			$this->logger->warning(
				'Dossiq: OpenRegister not available, skipping register initialization'
			);
			return;
		}

		try {
			// NOT forced. `force: true` bypasses OpenRegister's app-level import fast-skip
			// (which is gated on `$force === false`), so this step re-parsed the register
			// descriptor + register.d fragments and walked every register/schema on EVERY
			// upgrade — even when nothing changed. Forcing was never needed here: the version
			// passed to OR is content-addressed (`+frag.<md5 of the fragments>`), so a content
			// change already bumps the version and re-imports; OpenRegister#426 additionally
			// makes the gate content-aware. And the reconcile below runs unconditionally, so
			// schema config keys are still provisioned when the import is a no-op.
			$result = $this->settingsService->loadConfiguration(force: false);

			$this->reconcileAfterImport(output: $output);

			$this->reportImport(output: $output, result: $result);
		} catch (\Throwable $e) {
			$output->warning('Could not auto-configure Dossiq: ' . $e->getMessage());
			$this->logger->error(
				'Dossiq initialization failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end run()

	/**
	 * Put back what the import leaves out: schema config keys, declarative
	 * annotation blocks, per-role field rules and handling team rules.
	 *
	 * @param IOutput $output The output interface for progress reporting
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function reconcileAfterImport(IOutput $output): void {
		// Always reconcile EVERY *_schema appconfig key directly from
		// OpenRegister (idempotent). loadConfiguration() only maps schema
		// IDs that appear in the import RESULT; an already-imported instance
		// returns an empty schema list, which previously left
		// case_type_schema/status_type_schema/status_record_schema/
		// workflow_template_schema unset and broke status-name resolution +
		// the workflow board on a fresh deploy. Running the reconcile here
		// guarantees the keys are provisioned even when the import is a
		// no-op (or partially succeeds).
		$reconciled = $this->settingsService->reconcileSchemaConfig();
		$output->info('Dossiq schema config keys reconciled (' . $reconciled . ' written)');

		// Reconcile the declarative `x-openregister-*` annotation blocks
		// (calculations / references / lifecycle) onto the live schema
		// configuration. OpenRegister's import maps schema properties but
		// does not reliably round-trip these schema-level annotation blocks
		// on an already-imported instance, which would silently disable
		// auto-deadline / auto-identifier / initial-status on create.
		$reconciledCount = $this->settingsService->reconcileSchemaDeclarativeConfig();
		$output->info(
			'Dossiq declarative schema configuration reconciled (' . $reconciledCount . ' written)'
		);

		// 🔴 THE IMPORT REWRITES A SCHEMA'S PROPERTIES, AND THE PER-ROLE
		// FIELD RULES LIVE ON THEM. The reconcile above puts the schema-level
		// annotation blocks back; nothing puts back the
		// `properties.<field>.authorization` blocks a case type projected,
		// and OpenRegister answers a stripped field again the moment they are
		// gone. Nothing errors when that happens: the field is simply in the
		// response, for the role the rule exists to keep it from. So the
		// ledger is re-applied on every upgrade, idempotently.
		if ($this->fieldRoles->reapply() === true) {
			$output->info('Dossiq per-role field rules re-applied to the case schema');
		}

		// 🔴 THE SAME IMPORT WRITES THE CASE SCHEMA'S AUTHORIZATION FROM THE
		// REGISTER JSON, which carries the shipped block and not the handling
		// team rules. Without this every team stops seeing its cases until a
		// case type is saved (case-access-by-handling-team, REQ-ACC-10).
		if ($this->teamAccess->reapply() === true) {
			$output->info('Dossiq handling team rules written to the case schema');
		}

		// THE SAME IMPORT SHIPS THE DOCUMENT SCHEMA'S CLASSIFICATION BLOCK
		// WITHOUT THE TENANT'S CLEARANCES. Without this a group mapped to
		// `geheim` stops reading its secret documents through OpenRegister's
		// object API, and through dossiq's caller reads, after an upgrade.
		if ($this->clearances?->reapply() === true) {
			$output->info('Dossiq document clearances written to the document schema');
		}
	}//end reconcileAfterImport()

	/**
	 * Report the outcome of the configuration import.
	 *
	 * @param IOutput              $output The output interface for progress reporting
	 * @param array<string, mixed> $result The import result
	 *
	 * @return void
	 */
	private function reportImport(IOutput $output, array $result): void {
		if ($result['success'] === true) {
			$version = ($result['version'] ?? 'unknown');
			$output->info(
				'Dossiq configuration imported successfully (version: ' . $version . ')'
			);
			return;
		}

		$message = ($result['message'] ?? 'unknown error');
		$output->warning(
			'Dossiq configuration import issue: ' . $message
		);
	}//end reportImport()
}//end class
