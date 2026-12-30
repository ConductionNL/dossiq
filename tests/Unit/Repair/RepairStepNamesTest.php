<?php

/**
 * Every repair step names what it does, as `occ upgrade` and `occ maintenance:repair` print it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\ArmTermijnEngineTimers;
use OCA\Dossiq\Repair\AssignOpenCasesTheirCaseTypeTeam;
use OCA\Dossiq\Repair\BackfillCaseCustody;
use OCA\Dossiq\Repair\BackfillCaseLastActivity;
use OCA\Dossiq\Repair\BackfillCaseStatusStage;
use OCA\Dossiq\Repair\BackfillCaseTypeIdentifier;
use OCA\Dossiq\Repair\BackfillInformatieobjectMetadata;
use OCA\Dossiq\Repair\BackfillPortalParty;
use OCA\Dossiq\Repair\BackfillRoleHolderUid;
use OCA\Dossiq\Repair\CarryBagCheckSetting;
use OCA\Dossiq\Repair\InitializeSettings;
use OCA\Dossiq\Repair\LinkInFlightContractDecisionsRepair;
use OCA\Dossiq\Repair\LinkInFlightRemainingDecisionsRepair;
use OCA\Dossiq\Repair\MapLegacyArchivalActions;
use OCA\Dossiq\Repair\MigrateArchivalToOpenRegister;
use OCA\Dossiq\Repair\MigrateCasePlanStrings;
use OCA\Dossiq\Repair\MigrateWorkflowDefinitions;
use OCA\Dossiq\Repair\RealignStatutoryVocabulary;
use OCA\Dossiq\Repair\RearmBeslistermijnTimers;
use OCA\Dossiq\Repair\RecolourShippedStatusTypes;
use OCA\Dossiq\Repair\ReconcileCaseRecordGrants;
use OCA\Dossiq\Repair\RemoveRetiredIntegrationRows;
use OCA\Dossiq\Repair\RenameCollidingSchemaSlugs;
use OCA\Dossiq\Repair\RenameDutchValues;
use OCA\Dossiq\Repair\ReportShippedFlowAdoption;
use OCA\Dossiq\Repair\RestoreDeclaredBackgroundJobs;
use OCA\Dossiq\Repair\RetireUnscheduledBackgroundJobs;
use OCA\Dossiq\Repair\RunUpgradeRecordImports;
use OCA\Dossiq\Repair\SeedContributedCaseTypes;
use OCA\Dossiq\Repair\SeedGemachtigdeRoleType;
use OCA\Dossiq\Repair\SeedIntakeSources;
use OCA\Dossiq\Repair\SeedKccWerkplekData;
use OCP\Migration\IRepairStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The step names are read off an instance built without its constructor:
 * getName() needs none of the services the step runs on.
 */
#[CoversClass(\OCA\Dossiq\Repair\ArmTermijnEngineTimers::class)]
#[CoversClass(\OCA\Dossiq\Repair\AssignOpenCasesTheirCaseTypeTeam::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillCaseCustody::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillCaseLastActivity::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillCaseStatusStage::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillCaseTypeIdentifier::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillInformatieobjectMetadata::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillPortalParty::class)]
#[CoversClass(\OCA\Dossiq\Repair\BackfillRoleHolderUid::class)]
#[CoversClass(\OCA\Dossiq\Repair\CarryBagCheckSetting::class)]
#[CoversClass(\OCA\Dossiq\Repair\InitializeSettings::class)]
#[CoversClass(\OCA\Dossiq\Repair\LinkInFlightContractDecisionsRepair::class)]
#[CoversClass(\OCA\Dossiq\Repair\LinkInFlightRemainingDecisionsRepair::class)]
#[CoversClass(\OCA\Dossiq\Repair\MapLegacyArchivalActions::class)]
#[CoversClass(\OCA\Dossiq\Repair\MigrateArchivalToOpenRegister::class)]
#[CoversClass(\OCA\Dossiq\Repair\MigrateCasePlanStrings::class)]
#[CoversClass(\OCA\Dossiq\Repair\MigrateWorkflowDefinitions::class)]
#[CoversClass(\OCA\Dossiq\Repair\RealignStatutoryVocabulary::class)]
#[CoversClass(\OCA\Dossiq\Repair\RearmBeslistermijnTimers::class)]
#[CoversClass(\OCA\Dossiq\Repair\RecolourShippedStatusTypes::class)]
#[CoversClass(\OCA\Dossiq\Repair\ReconcileCaseRecordGrants::class)]
#[CoversClass(\OCA\Dossiq\Repair\RemoveRetiredIntegrationRows::class)]
#[CoversClass(\OCA\Dossiq\Repair\RenameCollidingSchemaSlugs::class)]
#[CoversClass(\OCA\Dossiq\Repair\RenameDutchValues::class)]
#[CoversClass(\OCA\Dossiq\Repair\ReportShippedFlowAdoption::class)]
#[CoversClass(\OCA\Dossiq\Repair\RestoreDeclaredBackgroundJobs::class)]
#[CoversClass(\OCA\Dossiq\Repair\RetireUnscheduledBackgroundJobs::class)]
#[CoversClass(\OCA\Dossiq\Repair\RunUpgradeRecordImports::class)]
#[CoversClass(\OCA\Dossiq\Repair\SeedContributedCaseTypes::class)]
#[CoversClass(\OCA\Dossiq\Repair\SeedGemachtigdeRoleType::class)]
#[CoversClass(\OCA\Dossiq\Repair\SeedIntakeSources::class)]
#[CoversClass(\OCA\Dossiq\Repair\SeedKccWerkplekData::class)]
class RepairStepNamesTest extends TestCase {

	/**
	 * Each step and the name it reports.
	 *
	 * @return array<string, array{0: class-string<IRepairStep>, 1: string}>
	 */
	public static function steps(): array {
		return [
			'ArmTermijnEngineTimers' => [ArmTermijnEngineTimers::class, 'Arm OpenRegister engine timers for in-flight Dossiq termijnen'],
			'AssignOpenCasesTheirCaseTypeTeam' => [AssignOpenCasesTheirCaseTypeTeam::class, 'Dossiq: give open cases without a team the handling team of their case type'],
			'BackfillCaseCustody' => [BackfillCaseCustody::class, 'Open the first chain-of-custody holding for every existing case'],
			'BackfillCaseLastActivity' => [BackfillCaseLastActivity::class, 'Date the last activity of existing cases (lastActivityAt)'],
			'BackfillCaseStatusStage' => [BackfillCaseStatusStage::class, 'Give existing cases the what-now stage of the status they sit in (statusStage)'],
			'BackfillCaseTypeIdentifier' => [BackfillCaseTypeIdentifier::class, 'Give existing cases the identifier of their case type (caseTypeIdentifier)'],
			'BackfillInformatieobjectMetadata' => [BackfillInformatieobjectMetadata::class, 'Back-fill ZGW informatieobject metadata for existing Dossiq dossier files'],
			'BackfillPortalParty' => [BackfillPortalParty::class, 'Give every Dossiq portal case its portal party'],
			'BackfillRoleHolderUid' => [BackfillRoleHolderUid::class, 'Give every Dossiq role row the Nextcloud user it binds'],
			'CarryBagCheckSetting' => [CarryBagCheckSetting::class, 'Keep the BAG check on where the old BAG client was switched on'],
			'InitializeSettings' => [InitializeSettings::class, 'Initialize Dossiq register and schemas via ConfigurationService'],
			'LinkInFlightContractDecisionsRepair' => [LinkInFlightContractDecisionsRepair::class, 'Link in-flight Dossiq contract/besluitvorming cases to decidesk Decisions'],
			'LinkInFlightRemainingDecisionsRepair' => [LinkInFlightRemainingDecisionsRepair::class, 'Link in-flight Dossiq bezwaar/advies/consultatie objects to decidesk Decisions'],
			'MapLegacyArchivalActions' => [MapLegacyArchivalActions::class, 'Map Dossiq result type archival actions retain and destroy onto bewaren and vernietigen'],
			'MigrateArchivalToOpenRegister' => [MigrateArchivalToOpenRegister::class, 'Migrate Dossiq archival/e-Depot state to OpenRegister'],
			'MigrateCasePlanStrings' => [MigrateCasePlanStrings::class, 'Carry each family plan\'s goal and trajectory text into goals and interventions'],
			'MigrateWorkflowDefinitions' => [MigrateWorkflowDefinitions::class, 'Backfill workflowTemplate definitions for existing caseTypes'],
			'RealignStatutoryVocabulary' => [RealignStatutoryVocabulary::class, 'Realign Dossiq statutory ZGW and StUF vocabularies'],
			'RearmBeslistermijnTimers' => [RearmBeslistermijnTimers::class, 'Re-arm Dossiq decision term timers so they breach the day after the last day'],
			'RecolourShippedStatusTypes' => [RecolourShippedStatusTypes::class, 'Give the statuses Dossiq ships the colour their boards draw'],
			'ReconcileCaseRecordGrants' => [ReconcileCaseRecordGrants::class, 'Give the people on each case their access to its private records'],
			'RemoveRetiredIntegrationRows' => [RemoveRetiredIntegrationRows::class, 'Delete the connection-status rows Dossiq no longer uses'],
			'RenameCollidingSchemaSlugs' => [RenameCollidingSchemaSlugs::class, 'Namespace the shillinq schema slugs that collided with another app'],
			'RenameDutchValues' => [RenameDutchValues::class, 'Translate stored dossiq Dutch enum values to English'],
			'ReportShippedFlowAdoption' => [ReportShippedFlowAdoption::class, 'Report which of Dossiq\'s shipped flows still need to be adopted'],
			'RestoreDeclaredBackgroundJobs' => [RestoreDeclaredBackgroundJobs::class, 'Put the missing Dossiq background jobs back on the job list'],
			'RetireUnscheduledBackgroundJobs' => [RetireUnscheduledBackgroundJobs::class, 'Remove the Dossiq background jobs that no longer run'],
			'RunUpgradeRecordImports' => [RunUpgradeRecordImports::class, 'Dossiq: move the records case types import on upgrade onto cases'],
			'SeedContributedCaseTypes' => [SeedContributedCaseTypes::class, 'Add the case types other installed apps contribute'],
			'SeedGemachtigdeRoleType' => [SeedGemachtigdeRoleType::class, 'Seed the generic Gemachtigde role type every case type offers'],
			'SeedIntakeSources' => [SeedIntakeSources::class, 'Seed dossiq intake channels into the OpenRegister intake-sources register'],
			'SeedKccWerkplekData' => [SeedKccWerkplekData::class, 'Seed default KCC-werkplek quick-actions and example belplannen'],
		];
	}//end steps()

	/**
	 * The step reports its name, non-empty and on one line.
	 *
	 * @param class-string<IRepairStep> $class The repair step.
	 * @param string                    $name  The name it reports.
	 *
	 * @return void
	 */
	#[DataProvider('steps')]
	public function testTheStepNamesWhatItDoes(string $class, string $name): void {
		$step = (new ReflectionClass($class))->newInstanceWithoutConstructor();

		$this->assertInstanceOf(expected: IRepairStep::class, actual: $step);
		$this->assertSame(expected: $name, actual: $step->getName());
		$this->assertStringNotContainsString(needle: "\n", haystack: $step->getName());
	}//end testTheStepNamesWhatItDoes()
}//end class
