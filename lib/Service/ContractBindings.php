<?php

/**
 * Bindings of the Kernel contracts to their Service implementations
 *
 * @category  Service
 * @package   OCA\Dossiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Review\DocumentAssessments;
use OCA\Dossiq\Kernel\Contracts\SupplementRequestResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\AanvullingsverzoekServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AccrualNoticeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AccruingAmountSettlerInterface;
use OCA\Dossiq\Kernel\Contracts\AcknowledgementServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ActiveOrganisationProfileInterface;
use OCA\Dossiq\Kernel\Contracts\AdmissibilityJudgementInterface;
use OCA\Dossiq\Kernel\Contracts\AdviceDelegationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AdviceServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AdviceTimerInterface;
use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AdvisoryCommitteeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AiAuditLogInterface;
use OCA\Dossiq\Kernel\Contracts\AiAuditServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AiOversightDelegationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AiServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AmountObjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AnonymisedCaseExportInterface;
use OCA\Dossiq\Kernel\Contracts\ApplicantTermNoteInterface;
use OCA\Dossiq\Kernel\Contracts\AppointmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AppointmentToolsInterface;
use OCA\Dossiq\Kernel\Contracts\ApprovalRequestInterface;
use OCA\Dossiq\Kernel\Contracts\ArchiveRequesterNoticeInterface;
use OCA\Dossiq\Kernel\Contracts\AssessedDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\AssigneeNarrowingInterface;
use OCA\Dossiq\Kernel\Contracts\AssigneeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\AutomaticActionFlowMigratorInterface;
use OCA\Dossiq\Kernel\Contracts\BagObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\BelplanRoutingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\BerichtenboxServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DossierExportPlanInterface;
use OCA\Dossiq\Kernel\Contracts\DossierRegisterInterface;
use OCA\Dossiq\Kernel\Contracts\BeschikkingGenerationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\BeschikkingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionDocumentToolsInterface;
use OCA\Dossiq\Kernel\Contracts\BesluitMaterialisationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\BesluitMigrationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\BesluitvormingPublishHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\BewijsstukServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RecordEntryTrailInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectionDecisionDelegationInterface;
use OCA\Dossiq\Kernel\Contracts\BounceActionInterface;
use OCA\Dossiq\Kernel\Contracts\BoundFormsCheckInterface;
use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Kernel\Contracts\BrcDocumentLinkHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\BulkJobHandoffInterface;
use OCA\Dossiq\Kernel\Contracts\BurgerIdentificationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CallbackServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessLinkServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessPurposeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActivityStampInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActNoticesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActsOverviewInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAssigneeWriterInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAssignmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAssistantServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAttentionFlagServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAttentionMarkerServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCaptureServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseChangesFeedInterface;
use OCA\Dossiq\Kernel\Contracts\CaseClassificationInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCollaborationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCompletenessInterface;
use OCA\Dossiq\Kernel\Contracts\CaseConversationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RelatedCaseStarterInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCustodyChainInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCustodyQueryInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDecisionAccessInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDefinitionExportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDefinitionImportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDestructionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentDraftsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentGenerationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentProvenanceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseEmailMatchPreferencesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseEmailMatchServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseEmailRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\CaseEmailServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFileCollectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseLifecycleServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseLinkSharesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseMatchSuggestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseMergeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Kernel\Contracts\CaseNextStatusInterface;
use OCA\Dossiq\Kernel\Contracts\CaseNumberRecognizerInterface;
use OCA\Dossiq\Kernel\Contracts\CaseNumberServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReferenceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseOutcomeProductIssuerInterface;
use OCA\Dossiq\Kernel\Contracts\CasePaymentReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CasePaymentStateInterface;
use OCA\Dossiq\Kernel\Contracts\CasePlanGoalsInterface;
use OCA\Dossiq\Kernel\Contracts\CasePlanInterventionsInterface;
use OCA\Dossiq\Kernel\Contracts\CasePlanProjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CasePlanReviewInterface;
use OCA\Dossiq\Kernel\Contracts\CasePriorityServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReassignmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRebindServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReceiptDatesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRecordGrantsBackfillInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRecordImportInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRecycleServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationDetailsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseResultWriterInterface;
use OCA\Dossiq\Kernel\Contracts\CaseReviewerAccessInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRiskAssessmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRoleProjectionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRoleVocabularyInterface;
use OCA\Dossiq\Kernel\Contracts\CaseRouterInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSeatsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseShareListInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSharingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseSplitExecutorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseStageDatesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTakeoverRequestInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTaskActionsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTeamAccessProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTeamMigrationInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTermsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\CaseToolsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTransferServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeAiFeaturesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeHandlingInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePackageChoiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePhasesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePublishServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePhaseCardsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeRetirementServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeRightsByRoleInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeRuleSentencesInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeStoreInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeTermsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeVersionChainInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeVersionWindowInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeViewsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseVersionMoveInterface;
use OCA\Dossiq\Kernel\Contracts\CaseVoorbladServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ChannelIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\ChecklistTemplateStoreInterface;
use OCA\Dossiq\Kernel\Contracts\CitizenLookupGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ClassificationSchemesInterface;
use OCA\Dossiq\Kernel\Contracts\CollectionLinkQueueInterface;
use OCA\Dossiq\Kernel\Contracts\CommitteeDelegationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CommunicationChannelInterface;
use OCA\Dossiq\Kernel\Contracts\ComplaintPatternsInterface;
use OCA\Dossiq\Kernel\Contracts\AdviceRequestBoardInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneBoardInterface;
use OCA\Dossiq\Kernel\Contracts\MyComplaintsInterface;
use OCA\Dossiq\Kernel\Contracts\RetentionReportInterface;
use OCA\Dossiq\Kernel\Contracts\ComplaintPatternsPdfInterface;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ConflictResolutionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ConnectedSystemCaseWriterInterface;
use OCA\Dossiq\Kernel\Contracts\ConnectionTestServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationReportsInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandatoryAdviceRequestsInterface;
use OCA\Dossiq\Kernel\Contracts\ContactMomentBridgeInterface;
use OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ContentTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ContractDecisionDelegationInterface;
use OCA\Dossiq\Kernel\Contracts\CoordinatorRequirementInterface;
use OCA\Dossiq\Kernel\Contracts\CorrespondenceLanguageConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\CoveredWorkInterface;
use OCA\Dossiq\Kernel\Contracts\CreateSubCaseHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\CreateTaskHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\CrossDomainExistenceInterface;
use OCA\Dossiq\Kernel\Contracts\DailyDigestComposerInterface;
use OCA\Dossiq\Kernel\Contracts\DashboardWidgetScopeInterface;
use OCA\Dossiq\Kernel\Contracts\DataSubjectRequestCaseInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineComplianceCalculatorInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineEscalationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineExtensionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineMonitoringSeedDataInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlinePauseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeadlineReportingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionAdviceServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionLetterInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DeclaredAccessExceptionsInterface;
use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DemoCaseloadReportInterface;
use OCA\Dossiq\Kernel\Contracts\DemoCaseloadSeedDataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ExampleSetLoaderInterface;
use OCA\Dossiq\Kernel\Contracts\DependentTermOfferInterface;
use OCA\Dossiq\Kernel\Contracts\DerivedStatusServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DigestDispatcherInterface;
use OCA\Dossiq\Kernel\Contracts\DigestPreferencesInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentAccessExceptionRuleInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentAccessExceptionWriterInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentApprovalClearanceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentCaseWriteGuardInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentCopierInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentIntegrityVerifierInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentProjectionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRedactionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentWriteGateInterface;
use OCA\Dossiq\Kernel\Contracts\DomainCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DoorlooptijdServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DoorverbindingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DossierUploadHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\DossierZipExporterInterface;
use OCA\Dossiq\Kernel\Contracts\DsoCaseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DsoDoorsturenNotifierInterface;
use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\DuplicatePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\EmailArchivalServiceInterface;
use OCA\Dossiq\Kernel\Contracts\EmailTemplateRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\EmployeeAlertAudienceInterface;
use OCA\Dossiq\Kernel\Contracts\EndOfDayServiceInterface;
use OCA\Dossiq\Kernel\Contracts\EngineInboxQueryInterface;
use OCA\Dossiq\Kernel\Contracts\EngineTaskGatewayInterface;
use OCA\Dossiq\Kernel\Contracts\EngineTaskInboxInterface;
use OCA\Dossiq\Kernel\Contracts\EvidenceMetadataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ExtensionNoticeInterface;
use OCA\Dossiq\Kernel\Contracts\ExternalConsultationLinkServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ExternalHomeInterface;
use OCA\Dossiq\Kernel\Contracts\ExternalInspectionRunInterface;
use OCA\Dossiq\Kernel\Contracts\FamilyPlanAccessInterface;
use OCA\Dossiq\Kernel\Contracts\FileDocumentLookupInterface;
use OCA\Dossiq\Kernel\Contracts\FileRequestServiceInterface;
use OCA\Dossiq\Kernel\Contracts\FileSetItemFilesInterface;
use OCA\Dossiq\Kernel\Contracts\FilinqMergeClientInterface;
use OCA\Dossiq\Kernel\Contracts\FilingFollowUpsInterface;
use OCA\Dossiq\Kernel\Contracts\FilterPipelineInterface;
use OCA\Dossiq\Kernel\Contracts\FindingRecorderInterface;
use OCA\Dossiq\Kernel\Contracts\FirstResponseOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\FirstRunReadinessInterface;
use OCA\Dossiq\Kernel\Contracts\FlowDecisionSubjectInterface;
use OCA\Dossiq\Kernel\Contracts\ForfeitInvoiceRaiserInterface;
use OCA\Dossiq\Kernel\Contracts\FormsIntakeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\FreezeRegistryInterface;
use OCA\Dossiq\Kernel\Contracts\FrozenRecordGuardInterface;
use OCA\Dossiq\Kernel\Contracts\GemachtigdeRoleTypeSeederInterface;
use OCA\Dossiq\Kernel\Contracts\GeneratedDocumentFilerInterface;
use OCA\Dossiq\Kernel\Contracts\GuardedCitizenLookupInterface;
use OCA\Dossiq\Kernel\Contracts\HandlerActsAsSystemInterface;
use OCA\Dossiq\Kernel\Contracts\HermiqAiFeatureClientInterface;
use OCA\Dossiq\Kernel\Contracts\HermiqAssistantClientInterface;
use OCA\Dossiq\Kernel\Contracts\HouseholdCasesInterface;
use OCA\Dossiq\Kernel\Contracts\InboundMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\IncidentStoreInterface;
use OCA\Dossiq\Kernel\Contracts\InformatieobjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\InspectionRunServiceInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeAccountInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeCaseTypesInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFormBindingCheckInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFormBindingInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFormBindingsInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeObjectDrainInterface;
use OCA\Dossiq\Kernel\Contracts\IntakePolicyInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeRequirementsInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeSourceSeederInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeToolsInterface;
use OCA\Dossiq\Kernel\Contracts\IntegrationModeInterface;
use OCA\Dossiq\Kernel\Contracts\IntegrationStatusServiceInterface;
use OCA\Dossiq\Kernel\Contracts\JsonEncodedStringPropertiesInterface;
use OCA\Dossiq\Kernel\Contracts\JunkRulesInterface;
use OCA\Dossiq\Kernel\Contracts\KccContactMomentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\KccWerkplekSeedDataServiceInterface;
use OCA\Dossiq\Kernel\Contracts\KpiAggregationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\LeaverHandoverServiceInterface;
use OCA\Dossiq\Kernel\Contracts\LhsLookupServiceInterface;
use OCA\Dossiq\Kernel\Contracts\LhsMatrixDecisionTableMigratorInterface;
use OCA\Dossiq\Kernel\Contracts\LhsRecommendationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\LinkedDocumentsReaderInterface;
use OCA\Dossiq\Kernel\Contracts\MailMessageSourceInterface;
use OCA\Dossiq\Kernel\Contracts\MailPartiesReportInterface;
use OCA\Dossiq\Kernel\Contracts\MajorCaseDeclarationInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatCheckServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatEscalatieServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatGebruikServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatImportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandaatRegistryServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MentionNotificationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MenuCaseTypesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneScheduleInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneStallActsInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneStallTimerInterface;
use OCA\Dossiq\Kernel\Contracts\MoveActionInterface;
use OCA\Dossiq\Kernel\Contracts\MunicipalRoleSetServiceInterface;
use OCA\Dossiq\Kernel\Contracts\NeedsInputDispatcherInterface;
use OCA\Dossiq\Kernel\Contracts\NoticeOfDefaultRowsInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectTypeCatalogueInterface;
use OCA\Dossiq\Kernel\Contracts\LinkableObjectTypesInterface;
use OCA\Dossiq\Kernel\Contracts\OnboardingStepGuideInterface;
use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Kernel\Contracts\OpenRegisterGrantsGatewayInterface;
use OCA\Dossiq\Kernel\Contracts\OpenWorkloadAgeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\OptOutGateInterface;
use OCA\Dossiq\Kernel\Contracts\OrganisationQuotaLimitsInterface;
use OCA\Dossiq\Kernel\Contracts\OrganisationRolesInterface;
use OCA\Dossiq\Kernel\Contracts\OutboundStateInterface;
use OCA\Dossiq\Kernel\Contracts\OutcomeCascadeInterface;
use OCA\Dossiq\Kernel\Contracts\OutstandingDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCA\Dossiq\Kernel\Contracts\PackageAdminTabsInterface;
use OCA\Dossiq\Kernel\Contracts\PackageInstallerInterface;
use OCA\Dossiq\Kernel\Contracts\PartnerMigrationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PartyIndicatorReaderInterface;
use OCA\Dossiq\Kernel\Contracts\PartyKindConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\PauseChaseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PauseReasonReaderInterface;
use OCA\Dossiq\Kernel\Contracts\PaymentScheduleOverviewInterface;
use OCA\Dossiq\Kernel\Contracts\PaymentScheduleRaiserInterface;
use OCA\Dossiq\Kernel\Contracts\PayoutReaderInterface;
use OCA\Dossiq\Kernel\Contracts\PayoutServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PenaltyPaymentRowsInterface;
use OCA\Dossiq\Kernel\Contracts\PermitChangeRefusedInterface;
use OCA\Dossiq\Kernel\Contracts\PermitPlateChangeInterface;
use OCA\Dossiq\Kernel\Contracts\PersonalAgendaItemServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PersonalQueueServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PersonalStageServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PersonLinkReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CompanyNumberLookupInterface;
use OCA\Dossiq\Kernel\Contracts\PersonNumberLookupInterface;
use OCA\Dossiq\Kernel\Contracts\PersonReachabilityInterface;
use OCA\Dossiq\Kernel\Contracts\PhaseTermServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PipelinqGatewayInterface;
use OCA\Dossiq\Kernel\Contracts\PlannedActionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\PlannedItemDefaultsInterface;
use OCA\Dossiq\Kernel\Contracts\PlatformEventTemplatesInterface;
use OCA\Dossiq\Kernel\Contracts\PortalWithdrawalTargetInterface;
use OCA\Dossiq\Kernel\Contracts\PrimaryTeamServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ProcessingTimeReportServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ProcessMiningServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ProgrammeConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\PublicationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\QueueSourceStatusInterface;
use OCA\Dossiq\Kernel\Contracts\QueueUrgencySettingsInterface;
use OCA\Dossiq\Kernel\Contracts\QueueViewPreferencesInterface;
use OCA\Dossiq\Kernel\Contracts\QuickActionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\QuotaGateInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCA\Dossiq\Kernel\Contracts\RecordSealInterface;
use OCA\Dossiq\Kernel\Contracts\RecordTemplateReaderInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\RemedyLodgingInterface;
use OCA\Dossiq\Kernel\Contracts\ReportAnswerInterface;
use OCA\Dossiq\Kernel\Contracts\ReportGroupingConsumerInterface;
use OCA\Dossiq\Kernel\Contracts\ReportingAudienceInterface;
use OCA\Dossiq\Kernel\Contracts\ReportingToolsInterface;
use OCA\Dossiq\Kernel\Contracts\ReportPeriodInterface;
use OCA\Dossiq\Kernel\Contracts\ReportRequestInterface;
use OCA\Dossiq\Kernel\Contracts\RequesterProjectionInterface;
use OCA\Dossiq\Kernel\Contracts\RequesterRegistrySubscriptionInterface;
use OCA\Dossiq\Kernel\Contracts\RestrictedDocumentReadersInterface;
use OCA\Dossiq\Kernel\Contracts\RetentionClocksInterface;
use OCA\Dossiq\Kernel\Contracts\RetiredNodeMapInterface;
use OCA\Dossiq\Kernel\Contracts\RetiredNodeRewriterInterface;
use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RoleLinkServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RolePermissionsInterface;
use OCA\Dossiq\Kernel\Contracts\RoleResolverServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RoutingRuleServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SamenwerkverzoekServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SatelliteOrphanScannerInterface;
use OCA\Dossiq\Kernel\Contracts\SavedMailImportInterface;
use OCA\Dossiq\Kernel\Contracts\ScanVerdictReaderInterface;
use OCA\Dossiq\Kernel\Contracts\SchemaScopeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ScoringSheetInterface;
use OCA\Dossiq\Kernel\Contracts\SenderBlocklistInterface;
use OCA\Dossiq\Kernel\Contracts\SendTemplateMessageHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SentimentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SessionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SetCaseAnswerHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SetStatusHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingValueRulesInterface;
use OCA\Dossiq\Kernel\Contracts\SettlementOverviewInterface;
use OCA\Dossiq\Kernel\Contracts\ShippedConfigurationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ShippedFlowAdoptionInterface;
use OCA\Dossiq\Kernel\Contracts\SignedPayoutCallbackInterface;
use OCA\Dossiq\Kernel\Contracts\SilenceCloseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SociaalDomeinStoreInterface;
use OCA\Dossiq\Kernel\Contracts\DecisionMovesInterface;
use OCA\Dossiq\Kernel\Contracts\StatusDeclarationsInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTypeLookupInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTypePaletteInterface;
use OCA\Dossiq\Kernel\Contracts\StoredDecisionTablesInterface;
use OCA\Dossiq\Kernel\Contracts\StufIntegriqBridgeInterface;
use OCA\Dossiq\Kernel\Contracts\StufRegisterAccessInterface;
use OCA\Dossiq\Kernel\Contracts\GrantRegisterExporterInterface;
use OCA\Dossiq\Kernel\Contracts\GrantServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionAuditServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RaiseDecisionHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SuspendTermHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\TakeBackWindowInterface;
use OCA\Dossiq\Kernel\Contracts\TaskAttachmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TaskEffectsInterface;
use OCA\Dossiq\Kernel\Contracts\TaskToolsInterface;
use OCA\Dossiq\Kernel\Contracts\TemplateLibraryServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuditLogServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantAuthenticationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantBillingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantContextInterface;
use OCA\Dossiq\Kernel\Contracts\TenantOnboardingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantQuotaServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermEndRollInterface;
use OCA\Dossiq\Kernel\Contracts\TermNotificationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermExpiryActsInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermsEndingFirstInterface;
use OCA\Dossiq\Kernel\Contracts\TermStatusClockInterface;
use OCA\Dossiq\Kernel\Contracts\TermToolsInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Kernel\Contracts\TranscriptionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TransferredCaseFollowInterface;
use OCA\Dossiq\Kernel\Contracts\TriageChannelInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use OCA\Dossiq\Kernel\Contracts\TussenrapportageServiceInterface;
use OCA\Dossiq\Kernel\Contracts\UnmatchedMailIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\UnpaidCaseGateInterface;
use OCA\Dossiq\Kernel\Contracts\VaststellingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\WalkthroughCompletionInterface;
use OCA\Dossiq\Kernel\Contracts\WithheldListRecorderInterface;
use OCA\Dossiq\Kernel\Contracts\AnonymisationAssistServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeTermInterface;
use OCA\Dossiq\Kernel\Contracts\AssessedDecisionInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentAssessmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosurePublicationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\WorkflowDefinitionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\WorkflowLifecycleGuardInterface;
use OCA\Dossiq\Kernel\Contracts\WorkflowTemplateFlowMigratorInterface;
use OCA\Dossiq\Kernel\Contracts\WorkingDaysInterface;
use OCA\Dossiq\Kernel\Contracts\WorkQueueServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseDocumentsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwJwtValidatorInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwRuleResultsInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Kernel\Contracts\ZtcCrossReferenceEnricherInterface;
use OCA\Dossiq\Kernel\Contracts\ZtcTypeNameResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ZtcUrlValidityFilterInterface;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Access\CaseDecisionAccess;
use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\Access\CaseRecordGrantsBackfill;
use OCA\Dossiq\Service\Access\CaseReviewerAccess;
use OCA\Dossiq\Service\Access\CaseTeamAccessProjector;
use OCA\Dossiq\Service\Access\OpenRegisterGrantsGateway;
use OCA\Dossiq\Lifecycle\OpenRegisterCaseMoves;
use OCA\Dossiq\Service\Access\OrganisationRoles;
use OCA\Dossiq\Service\Access\ReadableObjects;
use OCA\Dossiq\Service\Access\RolePermissions;
use OCA\Dossiq\Service\Actions\AutomaticActionFlowMigrator;
use OCA\Dossiq\Service\Activity\CaseActivityStamp;
use OCA\Dossiq\Service\Advice\AdviceTimer;
use OCA\Dossiq\Service\Ai\AiAuditLog;
use OCA\Dossiq\Service\Ai\AiAuditService;
use OCA\Dossiq\Service\Ai\AiOversightDelegationService;
use OCA\Dossiq\Service\Ai\CaseTypeAiFeatures;
use OCA\Dossiq\Service\Ai\ReportGroupingConsumer;
use OCA\Dossiq\Service\Assessment\AssessedDocuments;
use OCA\Dossiq\Service\Assessment\OutstandingDocuments;
use OCA\Dossiq\Service\Assistant\CaseAssistantService;
use OCA\Dossiq\Service\Assistant\HermiqAiFeatureClient;
use OCA\Dossiq\Service\Assistant\HermiqAssistantClient;
use OCA\Dossiq\Service\Consultation\MandatoryAdviceRequests;
use OCA\Dossiq\Service\Objection\AdvisoryCommitteeService;
use OCA\Dossiq\Service\Audit\RecordEntryTrail;
use OCA\Dossiq\Service\Objection\CommitteeDelegationService;
use OCA\Dossiq\Service\Objection\DecisionService;
use OCA\Dossiq\Service\Board\CaseChangesFeed;
use OCA\Dossiq\Service\Bulk\BulkJobHandoff;
use OCA\Dossiq\Service\CaseDefinition\PackageAdminTabs;
use OCA\Dossiq\Service\CaseDefinition\PackageInstaller;
use OCA\Dossiq\Service\Cases\ApprovalRequest;
use OCA\Dossiq\Service\Cases\CaseApprovalRoute;
use OCA\Dossiq\Service\Cases\CaseNextStatus;
use OCA\Dossiq\Service\Cases\CaseSplitExecutor;
use OCA\Dossiq\Service\Cases\ConnectedSystemCaseWriter;
use OCA\Dossiq\Service\Cases\ExternalHome;
use OCA\Dossiq\Service\Cases\HandlerActsAsSystem;
use OCA\Dossiq\Service\Cases\IncidentStore;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCA\Dossiq\Service\CaseType\CaseTypePhases;
use OCA\Dossiq\Service\CaseType\CaseTypeRightsByRole;
use OCA\Dossiq\Service\CaseType\CaseTypeRuleSentences;
use OCA\Dossiq\Service\CaseType\CaseTypePhaseCards;
use OCA\Dossiq\Service\CaseType\CaseTypeTerms;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionChain;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow;
use OCA\Dossiq\Service\CaseType\CaseVersionMove;
use OCA\Dossiq\Service\CaseType\PortalWithdrawalTarget;
use OCA\Dossiq\Service\Catalogue\ObjectTypeCatalogue;
use OCA\Dossiq\Service\Catalogue\LinkableObjectTypes;
use OCA\Dossiq\Service\Checklist\ChecklistTemplateStore;
use OCA\Dossiq\Service\Complaint\ComplaintPatterns;
use OCA\Dossiq\Service\Complaint\MyComplaints;
use OCA\Dossiq\Service\Consultation\AdviceRequestBoard;
use OCA\Dossiq\Service\Milestone\MilestoneBoard;
use OCA\Dossiq\Service\Archival\RetentionReport;
use OCA\Dossiq\Service\Complaint\ComplaintPatternsPdf;
use OCA\Dossiq\Service\Complaint\EmployeeAlertAudience;
use OCA\Dossiq\Service\Consultation\ConsultationAccessGuard;
use OCA\Dossiq\Service\Consultation\ConsultationReports;
use OCA\Dossiq\Service\Consultation\ExternalConsultationLinkService;
use OCA\Dossiq\Service\Conversation\CaseCaptureService;
use OCA\Dossiq\Service\Conversation\CaseConversationService;
use OCA\Dossiq\Service\Conversation\MajorCaseDeclaration;
use OCA\Dossiq\Service\Custody\CaseCustodyChain;
use OCA\Dossiq\Service\Custody\CaseCustodyQuery;
use OCA\Dossiq\Service\Custody\CaseTakeoverRequest;
use OCA\Dossiq\Service\Custody\DossierRegister;
use OCA\Dossiq\Service\Dashboard\DashboardWidgetScope;
use OCA\Dossiq\Service\DecisionAdvice\DecisionAdviceService;
use OCA\Dossiq\Service\DecisionDocument\AssessedDecision;
use OCA\Dossiq\Service\DecisionDocument\DecisionAuthority;
use OCA\Dossiq\Service\Mandate\DecidiqDecisionAuthority;
use OCA\Dossiq\Service\DecisionDocument\DecisionLetter;
use OCA\Dossiq\Service\SubCase\CaseObjectReader;
use OCA\Dossiq\Service\Dmn\StoredDecisionTables;
use OCA\Dossiq\Service\Documents\ScanVerdictReader;
use OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator;
use OCA\Dossiq\Service\Drafts\CaseDocumentDrafts;
use OCA\Dossiq\Service\Dso\DsoDoorsturenNotifier;
use OCA\Dossiq\Service\Dso\DsoObjectRepository;
use OCA\Dossiq\Service\Email\BounceAction;
use OCA\Dossiq\Service\Email\CaseEmailMatchPreferences;
use OCA\Dossiq\Service\Email\CaseEmailRepository;
use OCA\Dossiq\Service\Email\CaseNumberRecognizer;
use OCA\Dossiq\Service\Email\EmailTemplateRepository;
use OCA\Dossiq\Service\Email\Filters\FilterPipeline;
use OCA\Dossiq\Service\Email\InboundMailIntake;
use OCA\Dossiq\Service\Email\IntakeAccount;
use OCA\Dossiq\Service\Email\IntakeLog;
use OCA\Dossiq\Service\Email\IntakePolicy;
use OCA\Dossiq\Service\Email\JunkRules;
use OCA\Dossiq\Service\Email\MailMessageSource;
use OCA\Dossiq\Service\Email\MoveAction;
use OCA\Dossiq\Service\Email\OutboundState;
use OCA\Dossiq\Service\Email\SavedMailImport;
use OCA\Dossiq\Service\Email\SenderBlocklist;
use OCA\Dossiq\Service\Email\UnmatchedMailIntake;
use OCA\Dossiq\Service\Export\AnonymisedCaseExport;
use OCA\Dossiq\Service\External\IntegrationMode;
use OCA\Dossiq\Service\FileSet\FileSetItemFiles;
use OCA\Dossiq\Service\Finding\FindingRecorder;
use OCA\Dossiq\Service\Flow\CaseFlowActions;
use OCA\Dossiq\Service\Flow\RetiredNodeMap;
use OCA\Dossiq\Service\Flow\RetiredNodeRewriter;
use OCA\Dossiq\Service\Flow\ShippedFlowAdoption;
use OCA\Dossiq\Service\FrozenRecord\FreezeRegistry;
use OCA\Dossiq\Service\FrozenRecord\FrozenRecordGuard;
use OCA\Dossiq\Service\FrozenRecord\RecordSeal;
use OCA\Dossiq\Service\Gdpr\DataSubjectRequestCase;
use OCA\Dossiq\Service\Import\CaseRecordImport;
use OCA\Dossiq\Service\Inspection\ExternalInspectionRunService;
use OCA\Dossiq\Service\Inspection\InspectionRunService;
use OCA\Dossiq\Service\Intake\AdmissibilityJudgement;
use OCA\Dossiq\Service\Intake\AssigneeNarrowing;
use OCA\Dossiq\Service\Intake\BoundFormsCheck;
use OCA\Dossiq\Service\Intake\CaseClassification;
use OCA\Dossiq\Service\Intake\CaseCompleteness;
use OCA\Dossiq\Service\Intake\FilingFollowUps;
use OCA\Dossiq\Service\Intake\CaseMatchSuggestion;
use OCA\Dossiq\Service\Intake\CaseReceiptDates;
use OCA\Dossiq\Service\Intake\ChannelIntake;
use OCA\Dossiq\Service\Intake\ClassificationSchemes;
use OCA\Dossiq\Service\Intake\CollectionLinkQueue;
use OCA\Dossiq\Service\Intake\DuplicatePolicy;
use OCA\Dossiq\Service\Intake\IntakeCaseTypes;
use OCA\Dossiq\Service\Intake\IntakeFanOut;
use OCA\Dossiq\Service\Intake\IntakeFormBinding;
use OCA\Dossiq\Service\Intake\IntakeFormBindingCheck;
use OCA\Dossiq\Service\Intake\IntakeFormBindings;
use OCA\Dossiq\Service\Intake\IntakeObjectDrain;
use OCA\Dossiq\Service\Intake\IntakeRequirements;
use OCA\Dossiq\Service\Intake\IntakeSourceSeeder;
use OCA\Dossiq\Service\Intake\IntakeTermStart;
use OCA\Dossiq\Service\Intake\TriageChannel;
use OCA\Dossiq\Service\Intake\TriageSleep;
use OCA\Dossiq\Service\Kcc\CallbackService;
use OCA\Dossiq\Service\Kcc\ContactMomentService as KccContactMomentService;
use OCA\Dossiq\Service\Kcc\GuardedCitizenLookup;
use OCA\Dossiq\Service\Kcc\RoutingRuleService;
use OCA\Dossiq\Service\Lifecycle\ArchiveRequesterNotice;
use OCA\Dossiq\Service\Lifecycle\CaseActs;
use OCA\Dossiq\Service\Lifecycle\CaseActsOverview;
use OCA\Dossiq\Service\Lifecycle\SilenceCloseService;
use OCA\Dossiq\Service\Mandaat\MandaatRegistryService;
use OCA\Dossiq\Service\Mcp\AppointmentTools;
use OCA\Dossiq\Service\Mcp\DecisionDocumentTools;
use OCA\Dossiq\Service\Mcp\CaseTools;
use OCA\Dossiq\Service\Mcp\IntakeTools;
use OCA\Dossiq\Service\Mcp\ReportingTools;
use OCA\Dossiq\Service\Mcp\TaskTools;
use OCA\Dossiq\Service\Mcp\TermTools;
use OCA\Dossiq\Service\Milestone\MilestoneRepository;
use OCA\Dossiq\Service\Milestone\MilestoneSchedule;
use OCA\Dossiq\Service\Milestone\MilestoneStallActs;
use OCA\Dossiq\Service\Milestone\MilestoneStallTimer;
use OCA\Dossiq\Service\Money\AccrualNoticeService;
use OCA\Dossiq\Service\Money\AccruingAmountSettler;
use OCA\Dossiq\Service\Money\AmountObjectionService;
use OCA\Dossiq\Service\Money\CasePaymentReader;
use OCA\Dossiq\Service\Money\CasePaymentState;
use OCA\Dossiq\Service\Money\ForfeitInvoiceRaiser;
use OCA\Dossiq\Service\Money\PaymentScheduleOverview;
use OCA\Dossiq\Service\Money\PaymentScheduleRaiser;
use OCA\Dossiq\Service\Money\PayoutReader;
use OCA\Dossiq\Service\Money\PayoutService;
use OCA\Dossiq\Service\Money\SettlementOverview;
use OCA\Dossiq\Service\Money\SignedPayoutCallback;
use OCA\Dossiq\Service\Money\UnpaidCaseGate;
use OCA\Dossiq\Service\Notice\CaseActNotices;
use OCA\Dossiq\Service\Notification\PlatformEventTemplates;
use OCA\Dossiq\Service\Onboarding\WalkthroughCompletion;
use OCA\Dossiq\Service\Pause\PauseChaseService;
use OCA\Dossiq\Service\Pause\PauseReasonReader;
use OCA\Dossiq\Service\People\CaseRoleProjection;
use OCA\Dossiq\Service\People\CaseRoleVocabulary;
use OCA\Dossiq\Service\People\CaseSeats;
use OCA\Dossiq\Service\People\CoordinatorRequirement;
use OCA\Dossiq\Service\People\FileRequestService;
use OCA\Dossiq\Service\People\GemachtigdeRoleTypeSeeder;
use OCA\Dossiq\Service\People\LeaverHandoverService;
use OCA\Dossiq\Service\People\PartyIndicatorReader;
use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\People\CompanyNumberLookup;
use OCA\Dossiq\Service\People\PersonNumberLookup;
use OCA\Dossiq\Service\People\PersonReachability;
use OCA\Dossiq\Service\People\RequesterProjection;
use OCA\Dossiq\Service\Permit\PermitChangeRefused;
use OCA\Dossiq\Service\Permit\PermitPlateChange;
use OCA\Dossiq\Service\Pipelinq\ContactMomentBridge;
use OCA\Dossiq\Service\Pipelinq\CorrespondenceLanguageConsumer;
use OCA\Dossiq\Service\Pipelinq\PartyKindConsumer;
use OCA\Dossiq\Service\Pipelinq\PipelinqGateway;
use OCA\Dossiq\Service\Pipelinq\ProgrammeConsumer;
use OCA\Dossiq\Service\PlannedAction\PlannedActionService;
use OCA\Dossiq\Service\ProcessMining\ReportAnswer;
use OCA\Dossiq\Service\ProcessMining\ReportRequest;
use OCA\Dossiq\Service\Product\CaseOutcomeProductIssuer;
use OCA\Dossiq\Service\Publication\OutcomePublisher;
use OCA\Dossiq\Service\Publication\WithheldListRecorder;
use OCA\Dossiq\Service\Queue\DailyDigestComposer;
use OCA\Dossiq\Service\Queue\DigestDispatcher;
use OCA\Dossiq\Service\Queue\DigestPreferences;
use OCA\Dossiq\Service\Queue\EndOfDayService;
use OCA\Dossiq\Service\Queue\PersonalAgendaItemService;
use OCA\Dossiq\Service\Queue\PersonalQueueService;
use OCA\Dossiq\Service\Queue\PersonalStageService;
use OCA\Dossiq\Service\Queue\PlannedItemDefaults;
use OCA\Dossiq\Service\Queue\QueueSourceStatus;
use OCA\Dossiq\Service\Queue\QueueUrgencySettings;
use OCA\Dossiq\Service\Queue\QueueViewPreferences;
use OCA\Dossiq\Service\RecordTemplate\RecordTemplateReader;
use OCA\Dossiq\Service\Recycle\CaseDestructionService;
use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\RetentionClocks;
use OCA\Dossiq\Service\Redaction\AnonymisationAssist;
use OCA\Dossiq\Service\Redaction\DocumentRedactionService;
use OCA\Dossiq\Service\Registry\BagObjectReader;
use OCA\Dossiq\Service\Registry\RequesterRegistrySubscription;
use OCA\Dossiq\Service\Relation\CaseRelationDetails;
use OCA\Dossiq\Service\Relation\OutcomeCascade;
use OCA\Dossiq\Service\Relation\RoleLinkService;
use OCA\Dossiq\Service\Remedy\RemedyLodging;
use OCA\Dossiq\Service\Reporting\ProcessingTimeReportService;
use OCA\Dossiq\Service\Reporting\ReportingAudience;
use OCA\Dossiq\Service\Reporting\ReportPeriod;
use OCA\Dossiq\Service\Routing\CaseRouter;
use OCA\Dossiq\Service\Routing\RefusalOutcome;
use OCA\Dossiq\Service\Routing\TakeBackWindow;
use OCA\Dossiq\Service\Scoring\ScoringSheet;
use OCA\Dossiq\Service\Session\SessionService;
use OCA\Dossiq\Service\Settings\SchemaScopeResolver;
use OCA\Dossiq\Service\Settings\SettingValueRules;
use OCA\Dossiq\Service\Setup\ActiveOrganisationProfile;
use OCA\Dossiq\Service\Setup\CaseTypePackageChoice;
use OCA\Dossiq\Service\Setup\FirstRunReadiness;
use OCA\Dossiq\Service\Sharing\CaseAccessLinkService;
use OCA\Dossiq\Service\Sharing\CaseLinkShares;
use OCA\Dossiq\Service\Sharing\CaseShareList;
use OCA\Dossiq\Service\SociaalDomein\CasePlanGoals;
use OCA\Dossiq\Service\SociaalDomein\CasePlanInterventions;
use OCA\Dossiq\Service\SociaalDomein\CasePlanReview;
use OCA\Dossiq\Service\SociaalDomein\CrossDomainExistence;
use OCA\Dossiq\Service\SociaalDomein\FamilyPlanAccess;
use OCA\Dossiq\Service\SociaalDomein\HouseholdCases;
use OCA\Dossiq\Service\SociaalDomein\SociaalDomeinStore;
use OCA\Dossiq\Service\Starter\CaseTemplateService;
use OCA\Dossiq\Service\Starter\CaseTypeRetirementService;
use OCA\Dossiq\Service\Starter\ConnectionTestService;
use OCA\Dossiq\Service\Starter\ContentTemplateService;
use OCA\Dossiq\Service\Starter\DomainCopyService;
use OCA\Dossiq\Service\Starter\MunicipalRoleSetService;
use OCA\Dossiq\Service\Starter\ReusableProcessStepService;
use OCA\Dossiq\Service\Starter\ShippedConfigurationService;
use OCA\Dossiq\Service\Status\DerivedStatusService;
use OCA\Dossiq\Service\Status\StatusDeclarations;
use OCA\Dossiq\Service\Stuf\NeedsInputDispatcher;
use OCA\Dossiq\Service\Stuf\StufIntegriqBridge;
use OCA\Dossiq\Service\Stuf\StufRegisterAccess;
use OCA\Dossiq\Service\Grant\BewijsstukService;
use OCA\Dossiq\Service\Grant\GrantRegisterExporter;
use OCA\Dossiq\Service\Grant\GrantService;
use OCA\Dossiq\Service\Grant\InterimReportSteps;
use OCA\Dossiq\Service\Grant\VaststellingService;
use OCA\Dossiq\Service\Substitution\CoveredWork;
use OCA\Dossiq\Service\Support\CaseAssigneeWriter;
use OCA\Dossiq\Service\Support\CaseObjectReference;
use OCA\Dossiq\Service\Support\ConfiguredRegistryService;
use OCA\Dossiq\Service\Support\FlowDecisionSubject;
use OCA\Dossiq\Service\Support\JsonEncodedStringProperties;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\Dossiq\Service\Sync\ConflictResolutionService;
use OCA\Dossiq\Service\Task\CaseTaskActions;
use OCA\Dossiq\Service\Task\EngineInboxQuery;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Dossiq\Service\Task\EngineTaskInbox;
use OCA\Dossiq\Service\Task\TaskAttachmentService;
use OCA\Dossiq\Service\Task\TaskEffects;
use OCA\Dossiq\Service\Team\CaseTeamMigration;
use OCA\Dossiq\Service\Team\PrimaryTeamService;
use OCA\Dossiq\Service\Tenant\OnboardingStepGuide;
use OCA\Dossiq\Service\Term\ApplicantTermNote;
use OCA\Dossiq\Service\Term\DependentTermOffer;
use OCA\Dossiq\Service\Term\FirstResponseOutcome;
use OCA\Dossiq\Service\Term\RemedyExpiryActs;
use OCA\Dossiq\Service\Term\TermResolution;
use OCA\Dossiq\Service\Term\TermStatusClock;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\ExtensionNotice;
use OCA\Dossiq\Service\Term\NoticeOfDefaultRows;
use OCA\Dossiq\Service\Term\PenaltyPaymentRows;
use OCA\Dossiq\Service\Term\TermEndRoll;
use OCA\Dossiq\Service\Term\TermsEndingFirst;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use OCA\Dossiq\Service\Transfer\TransferredCaseFollow;
use OCA\Dossiq\Service\Transitions\BesluitvormingPublishHandler;
use OCA\Dossiq\Service\Transitions\CaseResultWriter;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use OCA\Dossiq\Service\Transitions\CreateSubCaseHandler;
use OCA\Dossiq\Service\Transitions\CreateTaskHandler;
use OCA\Dossiq\Service\Transitions\SendTemplateMessageHandler;
use OCA\Dossiq\Service\Transitions\SetCaseAnswerHandler;
use OCA\Dossiq\Service\Transitions\SetStatusHandler;
use OCA\Dossiq\Service\Transitions\RaiseDecisionHandler;
use OCA\Dossiq\Service\Transitions\StatusTypeLookup;
use OCA\Dossiq\Service\Transitions\SuspendTermHandler;
use OCA\Dossiq\Service\Enforcement\LhsMatrixDecisionTableMigrator;
use OCA\Dossiq\Service\Enforcement\LhsRecommendationService;
use OCA\Dossiq\Service\Workflow\WorkflowLifecycleGuard;
use OCA\Dossiq\Service\Workflow\WorkflowTemplateFlowMigrator;
use OCA\Dossiq\Service\WorkingDayCalculator;
use OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance;
use OCA\Dossiq\Service\CaseDocuments\CaseFileCollector;
use OCA\Dossiq\Service\CaseDocuments\DeclaredAccessExceptions;
use OCA\Dossiq\Service\CaseDocuments\DocumentAccessExceptionRule;
use OCA\Dossiq\Service\CaseDocuments\DocumentAccessExceptionWriter;
use OCA\Dossiq\Service\CaseDocuments\DocumentApprovalClearance;
use OCA\Dossiq\Service\CaseDocuments\DocumentCaseWriteGuard;
use OCA\Dossiq\Service\CaseDocuments\DocumentCopier;
use OCA\Dossiq\Service\CaseDocuments\DocumentIntegrityVerifier;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCA\Dossiq\Service\CaseDocuments\DocumentProjectionService;
use OCA\Dossiq\Service\CaseDocuments\DocumentRecordStore;
use OCA\Dossiq\Service\CaseDocuments\DocumentWriteGate;
use OCA\Dossiq\Service\CaseDocuments\DossierUploadHandler;
use OCA\Dossiq\Service\CaseDocuments\DossierZipExporter;
use OCA\Dossiq\Service\CaseDocuments\FileDocumentLookup;
use OCA\Dossiq\Service\CaseDocuments\GeneratedDocumentFiler;
use OCA\Dossiq\Service\CaseDocuments\InformatieobjectReader;
use OCA\Dossiq\Service\CaseDocuments\LinkedDocumentsReader;
use OCA\Dossiq\Service\CaseDocuments\MailPartiesReport;
use OCA\Dossiq\Service\CaseDocuments\RestrictedDocumentReaders;
use OCA\Dossiq\Service\Zgw\BrcCrossRegisterSync;
use OCA\Dossiq\Service\Zgw\BrcDocumentLinkHandler;
use OCA\Dossiq\Service\Zgw\ZgwRuleResults;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\Zgw\ZtcCrossReferenceEnricher;
use OCA\Dossiq\Service\Zgw\ZtcTypeNameResolver;
use OCA\Dossiq\Service\Zgw\ZtcUrlValidityFilter;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IContainer;
use Psr\Container\ContainerInterface;

/**
 * Nextcloud autowires concrete classes but not interfaces, so every contract
 * in OCA\Dossiq\Kernel\Contracts that a caller type-hints needs an alias to
 * the class that implements it. An alias resolves to the same shared instance
 * as the implementation itself.
 *
 * The aliases are written into dossiq's container when the first contract is
 * loaded, not in register(): register() runs on every Nextcloud request of
 * every app, and writing ~460 aliases there cost about 1 ms on each of them,
 * while most requests never touch a dossiq service. A contract is loaded
 * when dossiq's container reflects on it to resolve it, so the aliases are
 * there before that lookup falls back to them (DIContainer::query asks the
 * server container, which asks dossiq's container again by name).
 *
 * The one way past this is asking for a contract by name through another
 * container (\OCP\Server::get(SomeContractInterface::class)) before any
 * contract was loaded: that lookup does not fall back. Resolve contracts by
 * autowiring or through dossiq's own container (`$c->get()` in a registered
 * factory); ContractBindingsTest keeps lib/ free of the other way.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
final class ContractBindings {

	/**
	 * Every contract and the class that implements it.
	 *
	 * The list is data, not logic: one entry per contract, kept in one place so a
	 * new contract is one line here and a removed one leaves no wiring behind.
	 *
	 * @var array<class-string, class-string>
	 */
	private const ALIASES = [
		SupplementRequestResolutionInterface::class => AanvullingsverzoekResolutionService::class,
		AanvullingsverzoekServiceInterface::class => AanvullingsverzoekService::class,
		AccrualNoticeServiceInterface::class => AccrualNoticeService::class,
		AccruingAmountSettlerInterface::class => AccruingAmountSettler::class,
		AcknowledgementServiceInterface::class => AcknowledgementService::class,
		ActiveOrganisationProfileInterface::class => ActiveOrganisationProfile::class,
		AdmissibilityJudgementInterface::class => AdmissibilityJudgement::class,
		AdviceDelegationServiceInterface::class => AdviceDelegationService::class,
		AdviceServiceInterface::class => AdviceService::class,
		AdviceTimerInterface::class => AdviceTimer::class,
		AdvisoryBodyServiceInterface::class => AdvisoryBodyService::class,
		AdvisoryCommitteeServiceInterface::class => AdvisoryCommitteeService::class,
		AiAuditLogInterface::class => AiAuditLog::class,
		AiAuditServiceInterface::class => AiAuditService::class,
		AiOversightDelegationServiceInterface::class => AiOversightDelegationService::class,
		AiServiceInterface::class => AiService::class,
		AmountObjectionServiceInterface::class => AmountObjectionService::class,
		AnonymisedCaseExportInterface::class => AnonymisedCaseExport::class,
		ApplicantTermNoteInterface::class => ApplicantTermNote::class,
		AppointmentServiceInterface::class => AppointmentService::class,
		AppointmentToolsInterface::class => AppointmentTools::class,
		ApprovalRequestInterface::class => ApprovalRequest::class,
		ArchiveRequesterNoticeInterface::class => ArchiveRequesterNotice::class,
		AssessedDocumentsInterface::class => AssessedDocuments::class,
		AssigneeNarrowingInterface::class => AssigneeNarrowing::class,
		AssigneeResolverInterface::class => AssigneeResolver::class,
		AutomaticActionFlowMigratorInterface::class => AutomaticActionFlowMigrator::class,
		BagObjectReaderInterface::class => BagObjectReader::class,
		BelplanRoutingServiceInterface::class => BelplanRoutingService::class,
		BerichtenboxServiceInterface::class => BerichtenboxService::class,
		DossierExportPlanInterface::class => DossierExportPlan::class,
		DossierRegisterInterface::class => DossierRegister::class,
		BeschikkingGenerationServiceInterface::class => BeschikkingGenerationService::class,
		BeschikkingServiceInterface::class => BeschikkingService::class,
		DecisionDocumentToolsInterface::class => DecisionDocumentTools::class,
		DecisionAuthority::class => DecidiqDecisionAuthority::class,
		BesluitMaterialisationServiceInterface::class => BesluitMaterialisationService::class,
		BesluitMigrationServiceInterface::class => BesluitMigrationService::class,
		BesluitvormingPublishHandlerInterface::class => BesluitvormingPublishHandler::class,
		BewijsstukServiceInterface::class => BewijsstukService::class,
		RecordEntryTrailInterface::class => RecordEntryTrail::class,
		ObjectionDecisionDelegationInterface::class => BezwaarDecisionDelegationService::class,
		BounceActionInterface::class => BounceAction::class,
		BoundFormsCheckInterface::class => BoundFormsCheck::class,
		BrcCrossRegisterSyncInterface::class => BrcCrossRegisterSync::class,
		BrcDocumentLinkHandlerInterface::class => BrcDocumentLinkHandler::class,
		BulkJobHandoffInterface::class => BulkJobHandoff::class,
		BurgerIdentificationServiceInterface::class => BurgerIdentificationService::class,
		CallbackServiceInterface::class => CallbackService::class,
		CaseAccessQuestionInterface::class => CaseAccessQuestion::class,
		CaseAccessLinkServiceInterface::class => CaseAccessLinkService::class,
		CaseAccessPurposeServiceInterface::class => CaseAccessPurposeService::class,
		CaseActNoticesInterface::class => CaseActNotices::class,
		CaseActivityStampInterface::class => CaseActivityStamp::class,
		CaseActsInterface::class => CaseActs::class,
		CaseActsOverviewInterface::class => CaseActsOverview::class,
		CaseAssigneeWriterInterface::class => CaseAssigneeWriter::class,
		CaseAssignmentServiceInterface::class => CaseAssignmentService::class,
		CaseAssistantServiceInterface::class => CaseAssistantService::class,
		CaseAttentionFlagServiceInterface::class => CaseAttentionFlagService::class,
		CaseAttentionMarkerServiceInterface::class => CaseAttentionMarkerService::class,
		CaseCaptureServiceInterface::class => CaseCaptureService::class,
		CaseChangesFeedInterface::class => CaseChangesFeed::class,
		CaseClassificationInterface::class => CaseClassification::class,
		CaseCollaborationServiceInterface::class => CaseCollaborationService::class,
		CaseCompletenessInterface::class => CaseCompleteness::class,
		CaseConversationServiceInterface::class => CaseConversationService::class,
		CaseCopyServiceInterface::class => CaseCopyService::class,
		RelatedCaseStarterInterface::class => RelatedCaseStarter::class,
		CaseCustodyChainInterface::class => CaseCustodyChain::class,
		CaseCustodyQueryInterface::class => CaseCustodyQuery::class,
		CaseDateNormaliserInterface::class => CaseDateNormaliser::class,
		CaseDeadlineMirrorInterface::class => CaseDeadlineMirror::class,
		CaseDecisionAccessInterface::class => CaseDecisionAccess::class,
		CaseDefinitionExportServiceInterface::class => CaseDefinitionExportService::class,
		CaseDefinitionImportServiceInterface::class => CaseDefinitionImportService::class,
		CaseDestructionServiceInterface::class => CaseDestructionService::class,
		CaseDocumentDraftsInterface::class => CaseDocumentDrafts::class,
		CaseDocumentGenerationServiceInterface::class => CaseDocumentGenerationService::class,
		CaseDocumentProvenanceInterface::class => CaseDocumentProvenance::class,
		CaseEmailMatchPreferencesInterface::class => CaseEmailMatchPreferences::class,
		CaseEmailMatchServiceInterface::class => CaseEmailMatchService::class,
		CaseEmailRepositoryInterface::class => CaseEmailRepository::class,
		CaseEmailServiceInterface::class => CaseEmailService::class,
		CaseFieldRoleProjectorInterface::class => CaseFieldRoleProjector::class,
		CaseFileCollectorInterface::class => CaseFileCollector::class,
		CaseFlowActionsInterface::class => CaseFlowActions::class,
		CaseLifecycleServiceInterface::class => CaseLifecycleService::class,
		CaseLinkSharesInterface::class => CaseLinkShares::class,
		CaseMatchSuggestionInterface::class => CaseMatchSuggestion::class,
		FilingFollowUpsInterface::class => FilingFollowUps::class,
		CaseMergeServiceInterface::class => CaseMergeService::class,
		CaseApprovalRouteInterface::class => CaseApprovalRoute::class,
		CaseNextStatusInterface::class => CaseNextStatus::class,
		CaseNumberRecognizerInterface::class => CaseNumberRecognizer::class,
		CaseNumberServiceInterface::class => CaseNumberService::class,
		CaseObjectReaderInterface::class => CaseObjectReader::class,
		CaseObjectReferenceInterface::class => CaseObjectReference::class,
		CaseOutcomeProductIssuerInterface::class => CaseOutcomeProductIssuer::class,
		CasePaymentReaderInterface::class => CasePaymentReader::class,
		CasePaymentStateInterface::class => CasePaymentState::class,
		CasePlanGoalsInterface::class => CasePlanGoals::class,
		CasePlanInterventionsInterface::class => CasePlanInterventions::class,
		CasePlanProjectionServiceInterface::class => CasePlanProjectionService::class,
		CasePlanReviewInterface::class => CasePlanReview::class,
		CasePriorityServiceInterface::class => CasePriorityService::class,
		CaseReassignmentServiceInterface::class => CaseReassignmentService::class,
		CaseRebindServiceInterface::class => CaseRebindService::class,
		CaseReceiptDatesInterface::class => CaseReceiptDates::class,
		CaseRecordGrantsBackfillInterface::class => CaseRecordGrantsBackfill::class,
		CaseRecordImportInterface::class => CaseRecordImport::class,
		CaseRecycleServiceInterface::class => CaseRecycleService::class,
		CaseRelationDetailsInterface::class => CaseRelationDetails::class,
		CaseRelationServiceInterface::class => CaseRelationService::class,
		CaseResultWriterInterface::class => CaseResultWriter::class,
		CaseReviewerAccessInterface::class => CaseReviewerAccess::class,
		CaseRiskAssessmentServiceInterface::class => CaseRiskAssessmentService::class,
		CaseRoleProjectionInterface::class => CaseRoleProjection::class,
		CaseRoleVocabularyInterface::class => CaseRoleVocabulary::class,
		CaseRouterInterface::class => CaseRouter::class,
		CaseSeatsInterface::class => CaseSeats::class,
		CaseShareListInterface::class => CaseShareList::class,
		CaseSharingServiceInterface::class => CaseSharingService::class,
		CaseSplitExecutorInterface::class => CaseSplitExecutor::class,
		CaseStageDatesServiceInterface::class => CaseStageDatesService::class,
		CaseTakeoverRequestInterface::class => CaseTakeoverRequest::class,
		CaseTaskActionsInterface::class => CaseTaskActions::class,
		CaseTeamAccessProjectorInterface::class => CaseTeamAccessProjector::class,
		CaseTeamMigrationInterface::class => CaseTeamMigration::class,
		CaseTemplateServiceInterface::class => CaseTemplateService::class,
		CaseTermsServiceInterface::class => CaseTermsService::class,
		CaseTimelineInterface::class => CaseTimeline::class,
		CaseToolsInterface::class => CaseTools::class,
		CaseTransferServiceInterface::class => CaseTransferService::class,
		CaseTypeAiFeaturesInterface::class => CaseTypeAiFeatures::class,
		CaseTypeCopyServiceInterface::class => CaseTypeCopyService::class,
		CaseTypeHandlingInterface::class => CaseTypeHandling::class,
		CaseTypePackageChoiceInterface::class => CaseTypePackageChoice::class,
		CaseTypePhasesInterface::class => CaseTypePhases::class,
		CaseTypePublishServiceInterface::class => CaseTypePublishService::class,
		CaseTypeReaderInterface::class => CaseTypeReader::class,
		CaseTypeResolverInterface::class => CaseTypeResolver::class,
		CaseTypeRetirementServiceInterface::class => CaseTypeRetirementService::class,
		CaseTypeRightsByRoleInterface::class => CaseTypeRightsByRole::class,
		CaseTypeRuleSentencesInterface::class => CaseTypeRuleSentences::class,
		CaseTypeSlugResolverInterface::class => CaseTypeSlugResolver::class,
		CaseTypeStoreInterface::class => CaseTypeStore::class,
		CaseTypePhaseCardsInterface::class => CaseTypePhaseCards::class,
		CaseTypeTermsInterface::class => CaseTypeTerms::class,
		CaseTypeVersionChainInterface::class => CaseTypeVersionChain::class,
		CaseTypeVersionWindowInterface::class => CaseTypeVersionWindow::class,
		CaseTypeViewsInterface::class => CaseTypeViews::class,
		CaseVersionMoveInterface::class => CaseVersionMove::class,
		CaseVoorbladServiceInterface::class => CaseVoorbladService::class,
		ChannelIntakeInterface::class => ChannelIntake::class,
		ChecklistTemplateStoreInterface::class => ChecklistTemplateStore::class,
		CitizenLookupGuardInterface::class => CitizenLookupGuard::class,
		ClassificationSchemesInterface::class => ClassificationSchemes::class,
		CollectionLinkQueueInterface::class => CollectionLinkQueue::class,
		CommitteeDelegationServiceInterface::class => CommitteeDelegationService::class,
		CommunicationChannelInterface::class => CommunicationChannel::class,
		ComplaintPatternsInterface::class => ComplaintPatterns::class,
		MyComplaintsInterface::class => MyComplaints::class,
		AdviceRequestBoardInterface::class => AdviceRequestBoard::class,
		MilestoneBoardInterface::class => MilestoneBoard::class,
		RetentionReportInterface::class => RetentionReport::class,
		ComplaintPatternsPdfInterface::class => ComplaintPatternsPdf::class,
		ConfiguredRegistryServiceInterface::class => ConfiguredRegistryService::class,
		ConflictResolutionServiceInterface::class => ConflictResolutionService::class,
		ConnectedSystemCaseWriterInterface::class => ConnectedSystemCaseWriter::class,
		ConnectionTestServiceInterface::class => ConnectionTestService::class,
		ConsultationAccessGuardInterface::class => ConsultationAccessGuard::class,
		ConsultationReportsInterface::class => ConsultationReports::class,
		ConsultationServiceInterface::class => ConsultationService::class,
		MandatoryAdviceRequestsInterface::class => MandatoryAdviceRequests::class,
		ContactMomentBridgeInterface::class => ContactMomentBridge::class,
		ContactMomentServiceInterface::class => ContactMomentService::class,
		ContentTemplateServiceInterface::class => ContentTemplateService::class,
		ContractDecisionDelegationInterface::class => ContractDecisionDelegationService::class,
		CoordinatorRequirementInterface::class => CoordinatorRequirement::class,
		CorrespondenceLanguageConsumerInterface::class => CorrespondenceLanguageConsumer::class,
		CoveredWorkInterface::class => CoveredWork::class,
		CreateSubCaseHandlerInterface::class => CreateSubCaseHandler::class,
		CreateTaskHandlerInterface::class => CreateTaskHandler::class,
		CrossDomainExistenceInterface::class => CrossDomainExistence::class,
		DailyDigestComposerInterface::class => DailyDigestComposer::class,
		DashboardWidgetScopeInterface::class => DashboardWidgetScope::class,
		DataSubjectRequestCaseInterface::class => DataSubjectRequestCase::class,
		DeadlineComplianceCalculatorInterface::class => DeadlineComplianceCalculator::class,
		DeadlineEscalationServiceInterface::class => DeadlineEscalationService::class,
		DeadlineExtensionServiceInterface::class => DeadlineExtensionService::class,
		DeadlineMonitoringSeedDataInterface::class => DeadlineMonitoringSeedDataService::class,
		DeadlinePauseServiceInterface::class => DeadlinePauseService::class,
		DeadlineReportingServiceInterface::class => DeadlineReportingService::class,
		DecisionAdviceServiceInterface::class => DecisionAdviceService::class,
		DecisionLetterInterface::class => DecisionLetter::class,
		DecisionServiceInterface::class => DecisionService::class,
		DeclaredAccessExceptionsInterface::class => DeclaredAccessExceptions::class,
		SubCaseServiceInterface::class => SubCaseService::class,
		DemoCaseloadReportInterface::class => DemoCaseloadReport::class,
		DemoCaseloadSeedDataServiceInterface::class => DemoCaseloadSeedDataService::class,
		DemoDataServiceInterface::class => DemoDataService::class,
		ExampleSetLoaderInterface::class => ExampleSetLoader::class,
		DependentTermOfferInterface::class => DependentTermOffer::class,
		DerivedStatusServiceInterface::class => DerivedStatusService::class,
		DigestDispatcherInterface::class => DigestDispatcher::class,
		DigestPreferencesInterface::class => DigestPreferences::class,
		DocumentAccessExceptionRuleInterface::class => DocumentAccessExceptionRule::class,
		DocumentAccessExceptionWriterInterface::class => DocumentAccessExceptionWriter::class,
		DocumentApprovalClearanceInterface::class => DocumentApprovalClearance::class,
		DocumentCaseWriteGuardInterface::class => DocumentCaseWriteGuard::class,
		DocumentCopierInterface::class => DocumentCopier::class,
		DocumentIntegrityVerifierInterface::class => DocumentIntegrityVerifier::class,
		DocumentJoinHomingInterface::class => DocumentJoinHoming::class,
		DocumentProjectionServiceInterface::class => DocumentProjectionService::class,
		DocumentRecordStoreInterface::class => DocumentRecordStore::class,
		DocumentRedactionServiceInterface::class => DocumentRedactionService::class,
		DocumentWriteGateInterface::class => DocumentWriteGate::class,
		DomainCopyServiceInterface::class => DomainCopyService::class,
		DoorlooptijdServiceInterface::class => DoorlooptijdService::class,
		DoorverbindingServiceInterface::class => DoorverbindingService::class,
		DossierUploadHandlerInterface::class => DossierUploadHandler::class,
		DossierZipExporterInterface::class => DossierZipExporter::class,
		DsoCaseServiceInterface::class => DsoCaseService::class,
		DsoDoorsturenNotifierInterface::class => DsoDoorsturenNotifier::class,
		DsoObjectRepositoryInterface::class => DsoObjectRepository::class,
		DuplicatePolicyInterface::class => DuplicatePolicy::class,
		EmailArchivalServiceInterface::class => EmailArchivalService::class,
		EmailTemplateRepositoryInterface::class => EmailTemplateRepository::class,
		EmailTemplateServiceInterface::class => EmailTemplateService::class,
		EmployeeAlertAudienceInterface::class => EmployeeAlertAudience::class,
		EndOfDayServiceInterface::class => EndOfDayService::class,
		EngineInboxQueryInterface::class => EngineInboxQuery::class,
		EngineTaskGatewayInterface::class => EngineTaskGateway::class,
		EngineTaskInboxInterface::class => EngineTaskInbox::class,
		EvidenceMetadataServiceInterface::class => EvidenceMetadataService::class,
		ExtensionNoticeInterface::class => ExtensionNotice::class,
		ExternalConsultationLinkServiceInterface::class => ExternalConsultationLinkService::class,
		ExternalHomeInterface::class => ExternalHome::class,
		ExternalInspectionRunInterface::class => ExternalInspectionRunService::class,
		FamilyPlanAccessInterface::class => FamilyPlanAccess::class,
		FileDocumentLookupInterface::class => FileDocumentLookup::class,
		FileRequestServiceInterface::class => FileRequestService::class,
		FileSetItemFilesInterface::class => FileSetItemFiles::class,
		FilinqMergeClientInterface::class => FilinqMergeClient::class,
		FilterPipelineInterface::class => FilterPipeline::class,
		FindingRecorderInterface::class => FindingRecorder::class,
		FirstResponseOutcomeInterface::class => FirstResponseOutcome::class,
		FirstRunReadinessInterface::class => FirstRunReadiness::class,
		FlowDecisionSubjectInterface::class => FlowDecisionSubject::class,
		ForfeitInvoiceRaiserInterface::class => ForfeitInvoiceRaiser::class,
		FormsIntakeServiceInterface::class => FormsIntakeService::class,
		FreezeRegistryInterface::class => FreezeRegistry::class,
		FrozenRecordGuardInterface::class => FrozenRecordGuard::class,
		GemachtigdeRoleTypeSeederInterface::class => GemachtigdeRoleTypeSeeder::class,
		GeneratedDocumentFilerInterface::class => GeneratedDocumentFiler::class,
		GuardedCitizenLookupInterface::class => GuardedCitizenLookup::class,
		HandlerActsAsSystemInterface::class => HandlerActsAsSystem::class,
		HermiqAiFeatureClientInterface::class => HermiqAiFeatureClient::class,
		HermiqAssistantClientInterface::class => HermiqAssistantClient::class,
		HouseholdCasesInterface::class => HouseholdCases::class,
		InboundMailIntakeInterface::class => InboundMailIntake::class,
		IncidentStoreInterface::class => IncidentStore::class,
		InformatieobjectReaderInterface::class => InformatieobjectReader::class,
		InspectionRunServiceInterface::class => InspectionRunService::class,
		IntakeAccountInterface::class => IntakeAccount::class,
		IntakeCaseTypesInterface::class => IntakeCaseTypes::class,
		IntakeFanOutInterface::class => IntakeFanOut::class,
		IntakeFormBindingCheckInterface::class => IntakeFormBindingCheck::class,
		IntakeFormBindingInterface::class => IntakeFormBinding::class,
		IntakeFormBindingsInterface::class => IntakeFormBindings::class,
		IntakeLogInterface::class => IntakeLog::class,
		IntakeObjectDrainInterface::class => IntakeObjectDrain::class,
		IntakePolicyInterface::class => IntakePolicy::class,
		IntakeRequirementsInterface::class => IntakeRequirements::class,
		IntakeSourceSeederInterface::class => IntakeSourceSeeder::class,
		IntakeTermStartInterface::class => IntakeTermStart::class,
		IntakeToolsInterface::class => IntakeTools::class,
		IntegrationModeInterface::class => IntegrationMode::class,
		IntegrationStatusServiceInterface::class => IntegrationStatusService::class,
		JsonEncodedStringPropertiesInterface::class => JsonEncodedStringProperties::class,
		JunkRulesInterface::class => JunkRules::class,
		KccContactMomentServiceInterface::class => KccContactMomentService::class,
		KccWerkplekSeedDataServiceInterface::class => KccWerkplekSeedDataService::class,
		KpiAggregationServiceInterface::class => KpiAggregationService::class,
		LeaverHandoverServiceInterface::class => LeaverHandoverService::class,
		LhsLookupServiceInterface::class => LhsLookupService::class,
		LhsMatrixDecisionTableMigratorInterface::class => LhsMatrixDecisionTableMigrator::class,
		LhsRecommendationServiceInterface::class => LhsRecommendationService::class,
		LinkedDocumentsReaderInterface::class => LinkedDocumentsReader::class,
		MailMessageSourceInterface::class => MailMessageSource::class,
		MailPartiesReportInterface::class => MailPartiesReport::class,
		MajorCaseDeclarationInterface::class => MajorCaseDeclaration::class,
		MandaatCheckServiceInterface::class => MandaatCheckService::class,
		MandaatEscalatieServiceInterface::class => MandaatEscalatieService::class,
		MandaatGebruikServiceInterface::class => MandaatGebruikService::class,
		MandaatImportServiceInterface::class => MandaatImportService::class,
		MandaatRegistryServiceInterface::class => MandaatRegistryService::class,
		MentionNotificationServiceInterface::class => MentionNotificationService::class,
		MenuCaseTypesServiceInterface::class => MenuCaseTypesService::class,
		MilestoneRepositoryInterface::class => MilestoneRepository::class,
		MilestoneScheduleInterface::class => MilestoneSchedule::class,
		MilestoneServiceInterface::class => MilestoneService::class,
		MilestoneStallActsInterface::class => MilestoneStallActs::class,
		MilestoneStallTimerInterface::class => MilestoneStallTimer::class,
		MoveActionInterface::class => MoveAction::class,
		MunicipalRoleSetServiceInterface::class => MunicipalRoleSetService::class,
		NeedsInputDispatcherInterface::class => NeedsInputDispatcher::class,
		NoticeOfDefaultRowsInterface::class => NoticeOfDefaultRows::class,
		ObjectSchemaSlugResolverInterface::class => ObjectSchemaSlugResolver::class,
		ObjectTypeCatalogueInterface::class => ObjectTypeCatalogue::class,
		LinkableObjectTypesInterface::class => LinkableObjectTypes::class,
		OnboardingStepGuideInterface::class => OnboardingStepGuide::class,
		OpenRegisterCaseMovesInterface::class => OpenRegisterCaseMoves::class,
		OpenRegisterGrantsGatewayInterface::class => OpenRegisterGrantsGateway::class,
		OpenWorkloadAgeServiceInterface::class => OpenWorkloadAgeService::class,
		OptOutGateInterface::class => OptOutGate::class,
		OrganisationQuotaLimitsInterface::class => OrganisationQuotaLimits::class,
		OrganisationRolesInterface::class => OrganisationRoles::class,
		OutboundStateInterface::class => OutboundState::class,
		OutcomeCascadeInterface::class => OutcomeCascade::class,
		OutstandingDocumentsInterface::class => OutstandingDocuments::class,
		OwningCaseResolverInterface::class => OwningCaseResolver::class,
		PackageAdminTabsInterface::class => PackageAdminTabs::class,
		PackageInstallerInterface::class => PackageInstaller::class,
		PartnerMigrationServiceInterface::class => PartnerMigrationService::class,
		PartyIndicatorReaderInterface::class => PartyIndicatorReader::class,
		PartyKindConsumerInterface::class => PartyKindConsumer::class,
		PauseChaseServiceInterface::class => PauseChaseService::class,
		PauseReasonReaderInterface::class => PauseReasonReader::class,
		PaymentScheduleOverviewInterface::class => PaymentScheduleOverview::class,
		PaymentScheduleRaiserInterface::class => PaymentScheduleRaiser::class,
		PayoutReaderInterface::class => PayoutReader::class,
		PayoutServiceInterface::class => PayoutService::class,
		PenaltyPaymentRowsInterface::class => PenaltyPaymentRows::class,
		PermitChangeRefusedInterface::class => PermitChangeRefused::class,
		PermitPlateChangeInterface::class => PermitPlateChange::class,
		PersonLinkReaderInterface::class => PersonLinkReader::class,
		CompanyNumberLookupInterface::class => CompanyNumberLookup::class,
		PersonNumberLookupInterface::class => PersonNumberLookup::class,
		PersonReachabilityInterface::class => PersonReachability::class,
		PersonalAgendaItemServiceInterface::class => PersonalAgendaItemService::class,
		PersonalQueueServiceInterface::class => PersonalQueueService::class,
		PersonalStageServiceInterface::class => PersonalStageService::class,
		PhaseTermServiceInterface::class => PhaseTermService::class,
		PipelinqGatewayInterface::class => PipelinqGateway::class,
		PlannedActionServiceInterface::class => PlannedActionService::class,
		PlannedItemDefaultsInterface::class => PlannedItemDefaults::class,
		PlatformEventTemplatesInterface::class => PlatformEventTemplates::class,
		PortalWithdrawalTargetInterface::class => PortalWithdrawalTarget::class,
		PrimaryTeamServiceInterface::class => PrimaryTeamService::class,
		ProcessMiningServiceInterface::class => ProcessMiningService::class,
		ProcessingTimeReportServiceInterface::class => ProcessingTimeReportService::class,
		ProgrammeConsumerInterface::class => ProgrammeConsumer::class,
		PublicationServiceInterface::class => PublicationService::class,
		QueueSourceStatusInterface::class => QueueSourceStatus::class,
		QueueUrgencySettingsInterface::class => QueueUrgencySettings::class,
		QueueViewPreferencesInterface::class => QueueViewPreferences::class,
		QuickActionServiceInterface::class => QuickActionService::class,
		QuotaGateInterface::class => QuotaGate::class,
		ReadableObjectsInterface::class => ReadableObjects::class,
		RecordSealInterface::class => RecordSeal::class,
		RecordTemplateReaderInterface::class => RecordTemplateReader::class,
		RefusalOutcomeInterface::class => RefusalOutcome::class,
		RemedyLodgingInterface::class => RemedyLodging::class,
		ReportAnswerInterface::class => ReportAnswer::class,
		ReportGroupingConsumerInterface::class => ReportGroupingConsumer::class,
		ReportPeriodInterface::class => ReportPeriod::class,
		ReportRequestInterface::class => ReportRequest::class,
		ReportingAudienceInterface::class => ReportingAudience::class,
		ReportingToolsInterface::class => ReportingTools::class,
		RequesterProjectionInterface::class => RequesterProjection::class,
		RequesterRegistrySubscriptionInterface::class => RequesterRegistrySubscription::class,
		RestrictedDocumentReadersInterface::class => RestrictedDocumentReaders::class,
		RetentionClocksInterface::class => RetentionClocks::class,
		RetiredNodeMapInterface::class => RetiredNodeMap::class,
		RetiredNodeRewriterInterface::class => RetiredNodeRewriter::class,
		ReusableProcessStepServiceInterface::class => ReusableProcessStepService::class,
		RoleLinkServiceInterface::class => RoleLinkService::class,
		RolePermissionsInterface::class => RolePermissions::class,
		RoleResolverServiceInterface::class => RoleResolverService::class,
		RoutingRuleServiceInterface::class => RoutingRuleService::class,
		SamenwerkverzoekServiceInterface::class => SamenwerkverzoekService::class,
		SatelliteOrphanScannerInterface::class => SatelliteOrphanScanner::class,
		SavedMailImportInterface::class => SavedMailImport::class,
		ScanVerdictReaderInterface::class => ScanVerdictReader::class,
		SchemaScopeResolverInterface::class => SchemaScopeResolver::class,
		ScoringSheetInterface::class => ScoringSheet::class,
		SendTemplateMessageHandlerInterface::class => SendTemplateMessageHandler::class,
		SenderBlocklistInterface::class => SenderBlocklist::class,
		SentimentServiceInterface::class => SentimentService::class,
		SessionServiceInterface::class => SessionService::class,
		SetCaseAnswerHandlerInterface::class => SetCaseAnswerHandler::class,
		SetStatusHandlerInterface::class => SetStatusHandler::class,
		SettingValueRulesInterface::class => SettingValueRules::class,
		SettingsServiceInterface::class => SettingsService::class,
		SettlementOverviewInterface::class => SettlementOverview::class,
		ShippedConfigurationServiceInterface::class => ShippedConfigurationService::class,
		ShippedFlowAdoptionInterface::class => ShippedFlowAdoption::class,
		SignedPayoutCallbackInterface::class => SignedPayoutCallback::class,
		SilenceCloseServiceInterface::class => SilenceCloseService::class,
		SociaalDomeinStoreInterface::class => SociaalDomeinStore::class,
		DecisionMovesInterface::class => DecisionMoves::class,
		StatusDeclarationsInterface::class => StatusDeclarations::class,
		StatusTypeLookupInterface::class => StatusTypeLookup::class,
		StatusTypePaletteInterface::class => StatusTypePalette::class,
		StoredDecisionTablesInterface::class => StoredDecisionTables::class,
		StufIntegriqBridgeInterface::class => StufIntegriqBridge::class,
		StufRegisterAccessInterface::class => StufRegisterAccess::class,
		GrantRegisterExporterInterface::class => GrantRegisterExporter::class,
		GrantServiceInterface::class => GrantService::class,
		SubstitutionAuditServiceInterface::class => SubstitutionAuditService::class,
		SubstitutionServiceInterface::class => SubstitutionService::class,
		RaiseDecisionHandlerInterface::class => RaiseDecisionHandler::class,
		SuspendTermHandlerInterface::class => SuspendTermHandler::class,
		TakeBackWindowInterface::class => TakeBackWindow::class,
		TaskAttachmentServiceInterface::class => TaskAttachmentService::class,
		TaskEffectsInterface::class => TaskEffects::class,
		TaskToolsInterface::class => TaskTools::class,
		TemplateLibraryServiceInterface::class => TemplateLibraryService::class,
		TenantAuditLogServiceInterface::class => TenantAuditTrailService::class,
		TenantAuthenticationServiceInterface::class => TenantAuthenticationService::class,
		TenantBillingServiceInterface::class => TenantBillingService::class,
		TenantContextInterface::class => TenantContext::class,
		TenantOnboardingServiceInterface::class => TenantOnboardingService::class,
		TenantQuotaServiceInterface::class => TenantQuotaService::class,
		TenantServiceInterface::class => TenantService::class,
		TermEndRollInterface::class => TermEndRoll::class,
		TermResolutionInterface::class => TermResolution::class,
		TermExpiryActsInterface::class => RemedyExpiryActs::class,
		TermStatusClockInterface::class => TermStatusClock::class,
		TermToolsInterface::class => TermTools::class,
		TermNotificationServiceInterface::class => TermNotificationService::class,
		TermServiceInterface::class => TermService::class,
		TermTimerServiceInterface::class => TermTimerService::class,
		TermsEndingFirstInterface::class => TermsEndingFirst::class,
		TimelineKindsInterface::class => TimelineKinds::class,
		TranscriptionServiceInterface::class => TranscriptionService::class,
		TransferredCaseFollowInterface::class => TransferredCaseFollow::class,
		TriageChannelInterface::class => TriageChannel::class,
		TriageSleepInterface::class => TriageSleep::class,
		TussenrapportageServiceInterface::class => InterimReportSteps::class,
		UnmatchedMailIntakeInterface::class => UnmatchedMailIntake::class,
		UnpaidCaseGateInterface::class => UnpaidCaseGate::class,
		VaststellingServiceInterface::class => VaststellingService::class,
		AnonymisationAssistServiceInterface::class => AnonymisationAssist::class,
		CaseTypeTermInterface::class => \OCA\Dossiq\Service\Term\CaseTypeTerm::class,
		AssessedDecisionInterface::class => AssessedDecision::class,
		DocumentAssessmentServiceInterface::class => DocumentAssessments::class,
		WalkthroughCompletionInterface::class => WalkthroughCompletion::class,
		WithheldListRecorderInterface::class => WithheldListRecorder::class,
		DisclosurePublicationServiceInterface::class => OutcomePublisher::class,
		WorkQueueServiceInterface::class => WorkQueueService::class,
		WorkflowDefinitionServiceInterface::class => WorkflowDefinitionService::class,
		WorkflowLifecycleGuardInterface::class => WorkflowLifecycleGuard::class,
		WorkflowTemplateFlowMigratorInterface::class => WorkflowTemplateFlowMigrator::class,
		WorkingDaysInterface::class => WorkingDayCalculator::class,
		CaseDocumentsServiceInterface::class => CaseDocumentsService::class,
		ZgwBusinessRulesServiceInterface::class => ZgwBusinessRulesService::class,
		ZgwDocumentServiceInterface::class => ZgwDocumentService::class,
		ZgwJwtValidatorInterface::class => ZgwJwtValidator::class,
		ZgwMappingServiceInterface::class => ZgwMappingService::class,
		ZgwRuleResultsInterface::class => ZgwRuleResults::class,
		ZgwServiceInterface::class => ZgwService::class,
		ZrcStatusEffectsInterface::class => ZrcStatusEffects::class,
		ZtcCrossReferenceEnricherInterface::class => ZtcCrossReferenceEnricher::class,
		ZtcTypeNameResolverInterface::class => ZtcTypeNameResolver::class,
		ZtcUrlValidityFilterInterface::class => ZtcUrlValidityFilter::class,
	];

	/**
	 * The namespace every contract lives in.
	 */
	public const CONTRACT_NAMESPACE = 'OCA\\Dossiq\\Kernel\\Contracts\\';

	/**
	 * Bind the contracts on first use, or through the context when the container cannot take aliases.
	 *
	 * Nextcloud hands every app a container that takes aliases; the context is
	 * the fallback for one that does not, at the old cost.
	 *
	 * @param IRegistrationContext $context   Registration context
	 * @param ContainerInterface   $container Dossiq's own container
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function register(IRegistrationContext $context, ContainerInterface $container): void {
		if ($container instanceof IContainer) {
			$this->bindOnFirstUse(container: $container);
			return;
		}

		foreach (self::ALIASES as $contract => $implementation) {
			$context->registerServiceAlias($contract, $implementation);
		}
	}//end register()

	/**
	 * Alias every contract to its implementation once the first contract is loaded.
	 *
	 * Registers an autoloader ahead of the others that only watches; on the
	 * first contract it unregisters itself, writes the aliases and lets the
	 * regular autoloader load the file.
	 *
	 * @param IContainer $container Dossiq's own container
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function bindOnFirstUse(IContainer $container): void {
		$watcher = null;
		$watcher = function (string $class) use ($container, &$watcher): void {
			if (str_starts_with($class, self::CONTRACT_NAMESPACE) === false) {
				return;
			}

			spl_autoload_unregister($watcher);
			$this->bind(container: $container);
		};
		spl_autoload_register($watcher, true, true);
	}//end bindOnFirstUse()

	/**
	 * Alias every contract to its implementation now.
	 *
	 * @param IContainer $container Dossiq's own container
	 *
	 * @return void
	 *
	 * @spec exclude Composition root wiring, no functional requirement.
	 */
	public function bind(IContainer $container): void {
		foreach (self::ALIASES as $contract => $implementation) {
			$container->registerAlias($contract, $implementation);
		}
	}//end bind()
}//end class
