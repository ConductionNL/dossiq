<?php

/**
 * Dossiq Route Configuration
 *
 * Defines all HTTP routes for the Dossiq application.
 *
 * @category Routes
 * @package  OCA\Dossiq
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
 */

declare(strict_types=1);

// The mechanical boilerplate routes — dashboard#page (`/`), the SPA catch-all
// (`/{path}`), settings#index/create/load, preferences#getPreference/setPreference,
// metrics#index and health#index — are now provided by the OpenRegister AppHost
// canonical route table (ADR-040). URLs, verbs and route names are unchanged.
// The dossiq-bespoke dashboard PWA assets (dashboard#serviceWorker /
// dashboard#webManifest) and every domain route below are passed through as
// `$extra`; they are inserted before the catch-all so they keep priority.
//
// ⚠️ The AppHost builder is invoked through a `class_exists()` guard. Nextcloud
// `include`s this file for EVERY dossiq request, so an unguarded static call
// to a class in another app makes every route in the app fatal with HTTP 500
// when openregister is absent — not just the AppHost ones. Dossiq does not
// declare `<app>openregister</app>`, so an admin can create exactly that
// configuration. Fixing only the controllers MOVES the fatal here rather than
// removing it. The fallback branch below reproduces `Routes::standard()`'s
// output locally so dossiq still routes without openregister.
// See decidesk#377 / #388.
$extra = [
        // Backend manifest delta — case-type navigation (case-type-navigation).
        // Consumed by useAppManifest('dossiq', bundled, { mergeStrategy: 'delta' }).
    ['name' => 'manifest#manifest',  'url' => '/api/manifest',           'verb' => 'GET'],
        // The current user's primary team, for the @myTeam filter token (my-team-queue).
    ['name' => 'myTeam#show', 'url' => '/api/me/team', 'verb' => 'GET'],

        // AI-Assisted Processing (specific endpoints precede wildcard routes).
    ['name' => 'ai#classify',        'url' => '/api/ai/classify',        'verb' => 'POST'],
    ['name' => 'ai#extract',         'url' => '/api/ai/extract',         'verb' => 'POST'],
    ['name' => 'ai#ask',             'url' => '/api/ai/ask',             'verb' => 'POST'],
    ['name' => 'ai#summarize',       'url' => '/api/ai/summarize',       'verb' => 'POST'],
    ['name' => 'ai#suggestRouting',  'url' => '/api/ai/suggest-routing', 'verb' => 'POST'],
    ['name' => 'ai#suggestNext',     'url' => '/api/ai/suggest-next',    'verb' => 'POST'],
        // First-time setup wizard (ADR-042)
    ['name' => 'setup#status',       'url' => '/api/setup/status',              'verb' => 'GET'],
    ['name' => 'setup#saveConfig',   'url' => '/api/setup/config',              'verb' => 'POST'],
    ['name' => 'setup#runAction',    'url' => '/api/setup/action/{actionId}',   'verb' => 'POST'],
    ['name' => 'ai#recordAction',    'url' => '/api/ai/record-action',   'verb' => 'POST'],
    ['name' => 'ai#auditIndex',      'url' => '/api/ai/audit',           'verb' => 'GET'],
    ['name' => 'aiAuditExport#export', 'url' => '/api/ai/audit/export',  'verb' => 'GET'],
    ['name' => 'aiSettings#getSettings',    'url' => '/api/ai/settings',  'verb' => 'GET'],
    ['name' => 'aiSettings#updateSettings', 'url' => '/api/ai/settings', 'verb' => 'POST'],
    ['name' => 'aiSettings#healthCheck',   'url' => '/api/ai/health',    'verb' => 'POST'],

        // Case assistant via Hermiq (case-assistant-via-hermiq): thin consumer
        // surface — conversational assistance is delegated to Hermiq's
        // case-assistant-surface; this app only enriches with case context.
    ['name' => 'assistant#availability', 'url' => '/api/assistant/availability', 'verb' => 'GET'],
    ['name' => 'assistant#converse',     'url' => '/api/assistant/converse',     'verb' => 'POST'],
    // Which AI features a case type offers, and where each one runs. The
    // declaration is read locally first, so an undeclared case type reaches
    // no network at all (REQ-AIC-01).
    ['name' => 'assistant#aiFeatures',   'url' => '/api/assistant/ai-features',  'verb' => 'GET'],
    ['name' => 'assistant#prompts',      'url' => '/api/assistant/prompts',      'verb' => 'GET'],
    ['name' => 'reportGroup#show',     'url' => '/api/report-group',           'verb' => 'GET'],

        // KCC Klantcontact (kcc-klantcontact-integratie).
        // Static/verb routes precede the {id} wildcard routes.
    ['name' => 'kccRouting#evaluate', 'url' => '/api/kcc/routing/evaluate', 'verb' => 'POST'],
    ['name' => 'kccRouting#index',    'url' => '/api/kcc/routing-rules', 'verb' => 'GET'],
    ['name' => 'kccRouting#create',   'url' => '/api/kcc/routing-rules', 'verb' => 'POST'],
    ['name' => 'kccRouting#update',   'url' => '/api/kcc/routing-rules/{id}', 'verb' => 'PUT'],
    ['name' => 'kccRouting#destroy',  'url' => '/api/kcc/routing-rules/{id}', 'verb' => 'DELETE'],


    ['name' => 'kccContact#indexCallbacks',  'url' => '/api/kcc/callback-requests', 'verb' => 'GET'],
    ['name' => 'kccContact#scheduleCallback', 'url' => '/api/kcc/callback-requests', 'verb' => 'POST'],
    ['name' => 'kccContact#cancelCallback',  'url' => '/api/kcc/callback-requests/{id}/cancel', 'verb' => 'POST'],

    ['name' => 'kccContact#index',   'url' => '/api/kcc/contact-moments', 'verb' => 'GET'],
    ['name' => 'kccContact#create',  'url' => '/api/kcc/contact-moments', 'verb' => 'POST'],
    ['name' => 'kccContact#related', 'url' => '/api/kcc/contact-moments/{id}/related', 'verb' => 'GET'],
    ['name' => 'kccContact#show',    'url' => '/api/kcc/contact-moments/{id}', 'verb' => 'GET'],
    ['name' => 'kccContact#update',  'url' => '/api/kcc/contact-moments/{id}', 'verb' => 'PUT'],

        // Subsidieverlening-keten (subsidieverlening-keten spec) — AWB titel 4.2.
        // Static/verb routes precede the {id} wildcard routes; the public
        // subsidieregister feed precedes the authenticated /api/subsidies list.
    ['name' => 'subsidieRegister#export', 'url' => '/api/subsidies/register/export', 'verb' => 'GET'],
    ['name' => 'subsidie#index',  'url' => '/api/subsidies', 'verb' => 'GET'],
    ['name' => 'subsidie#create', 'url' => '/api/subsidies', 'verb' => 'POST'],
    ['name' => 'subsidie#createTussenrapportage', 'url' => '/api/subsidies/uitvoeringen/{uitvoeringId}/tussenrapportages', 'verb' => 'POST'],
    ['name' => 'subsidie#approveTussenrapportage', 'url' => '/api/subsidies/tussenrapportages/{reportId}/beoordelen', 'verb' => 'POST'],
        // The placeholder names bind BY NAME to the method parameters, not by
        // position, so a placeholder that does not match the method's parameter
        // name resolves to null and the Dispatcher answers HTTP 400. These three were
        // {vaststellingId}/{beschikkingId} against $determinationId/$decisionId
        // and answered HTTP 400 on every call.
    ['name' => 'subsidie#finalizeVaststelling', 'url' => '/api/subsidies/vaststellingen/{determinationId}/vast', 'verb' => 'POST'],
        // The manager imposes a recovery the settlement proposed (grant-cases-from-application-to-settlement 1.2b).
    ['name' => 'grantRecovery#impose', 'url' => '/api/subsidies/terugvorderingen/{recoveryId}/opleggen', 'verb' => 'POST'],
    ['name' => 'subsidie#signBeschikking', 'url' => '/api/subsidies/beschikkingen/{decisionId}/sign', 'verb' => 'POST'],
    ['name' => 'subsidie#publishBeschikking', 'url' => '/api/subsidies/beschikkingen/{decisionId}/publish', 'verb' => 'POST'],
    ['name' => 'subsidie#transition', 'url' => '/api/subsidies/{id}/transition', 'verb' => 'POST'],
    ['name' => 'subsidie#createBeschikking', 'url' => '/api/subsidies/{id}/beschikking', 'verb' => 'POST'],

        // ZGW Mapping Management.
    ['name' => 'zgwMapping#index', 'url' => '/api/zgw-mappings', 'verb' => 'GET'],
    ['name' => 'zgwMapping#show', 'url' => '/api/zgw-mappings/{resourceKey}', 'verb' => 'GET'],
    ['name' => 'zgwMapping#update', 'url' => '/api/zgw-mappings/{resourceKey}', 'verb' => 'PUT'],
    ['name' => 'zgwMapping#destroy', 'url' => '/api/zgw-mappings/{resourceKey}', 'verb' => 'DELETE'],
    ['name' => 'zgwMapping#reset', 'url' => '/api/zgw-mappings/{resourceKey}/reset', 'verb' => 'POST'],

        // Case Definition Portability (export/import zaaktype packages).
    ['name' => 'caseDefinition#export', 'url' => '/api/case-definitions/export', 'verb' => 'POST'],
    ['name' => 'caseDefinition#validate', 'url' => '/api/case-definitions/validate', 'verb' => 'POST'],
    ['name' => 'caseDefinition#import', 'url' => '/api/case-definitions/import', 'verb' => 'POST'],

        // Case type duplicate (zaaktype-copy) + draft-only guarded delete.
    ['name' => 'caseDefinition#copy',   'url' => '/api/case-definitions/{id}/copy', 'verb' => 'POST'],
        // The next version of a published case type. A separate gesture from
        // copy because it means something different: same case type, later on,
        // with the running cases left on the version they started under.
    ['name' => 'caseDefinition#newVersion', 'url' => '/api/case-definitions/{id}/new-version', 'verb' => 'POST'],
        // The effective blueprint of a case type (its own rows merged with its
        // parent's) and the validate-then-publish gesture. Keyed on the case
        // type rather than on a definition package, so they sit under
        // /api/case-types and on their own controller.
    ['name' => 'caseType#blueprint',       'url' => '/api/case-types/{id}/blueprint',        'verb' => 'GET'],
    ['name' => 'caseTypePhases#index',     'url' => '/api/case-types/{id}/phases',           'verb' => 'GET'],
    ['name' => 'caseTypeTerms#index',      'url' => '/api/case-types/{id}/terms',            'verb' => 'GET'],
    // Board DqCaseType Fasen en taken: the Handling and Reusable steps cards (case-type-phases-tab-cards).
    ['name' => 'caseTypePhaseCards#handling',      'url' => '/api/case-types/{id}/handling',       'verb' => 'GET'],
    ['name' => 'caseTypePhaseCards#reusableSteps', 'url' => '/api/case-types/{id}/reusable-steps', 'verb' => 'GET'],
    ['name' => 'caseTypePhaseCards#boundForms',    'url' => '/api/case-types/{id}/bound-forms',    'verb' => 'GET'],
    ['name' => 'caseTypeRules#index',      'url' => '/api/case-types/{id}/rules',            'verb' => 'GET'],
    ['name' => 'priorityRaiseRule#index',  'url' => '/api/priority/raise-rule',              'verb' => 'GET'],
    ['name' => 'caseTypeRights#index',     'url' => '/api/case-types/{id}/rights-by-role',   'verb' => 'GET'],
    ['name' => 'caseType#validatePublish', 'url' => '/api/case-types/{id}/publish/validate', 'verb' => 'GET'],
    ['name' => 'caseType#publish',         'url' => '/api/case-types/{id}/publish',          'verb' => 'POST'],
    ['name' => 'caseTypeListColumns#update', 'url' => '/api/case-types/{id}/list-columns/{name}', 'verb' => 'PUT'],
        // The case surfaces that read and act through pipelinq
        // (parties-and-contact-moments-consume-pipelinq, boards
        // DqZaakContactmomenten, DqZaakPartijen, DqCaseType).
    // A party's open pipelinq tickets by master entity (organisation-open-tickets).
    ['name' => 'partyTicket#openTicketCounts', 'url' => '/api/parties/open-tickets',      'verb' => 'GET'],
    ['name' => 'partyTicket#openTickets',      'url' => '/api/parties/open-tickets/list', 'verb' => 'GET'],
    // Who owns a person or company, from integriq when installed (party-ownership-from-integriq, #3187).
    ['name' => 'partyOwnership#show',          'url' => '/api/parties/{id}/ownership',    'verb' => 'GET'],
    ['name' => 'personReachability#show',      'url' => '/api/people/{id}/reachability',  'verb' => 'GET'],
    ['name' => 'personLookup#lookup',          'url' => '/api/people/lookup',             'verb' => 'POST'],
    ['name' => 'companyLookup#lookup',         'url' => '/api/companies/lookup',          'verb' => 'POST'],
    ['name' => 'caseNextStatus#show',          'url' => '/api/cases/{caseId}/next-status', 'verb' => 'GET'],
    // Board DqNota Parafen: the sign-off route decidiq holds for the case.
    ['name' => 'caseApprovalRoute#show',       'url' => '/api/cases/{caseId}/approval-route', 'verb' => 'GET'],
    ['name' => 'caseApprovalRoute#record',     'url' => '/api/cases/{caseId}/approval-route/actions', 'verb' => 'POST'],
    // The instalments of the payment schedules on a case's decisions, with their states and totals (grant-cases-from-application-to-settlement).
    ['name' => 'paymentSchedule#forCase', 'url' => '/api/cases/{caseId}/payment-schedule', 'verb' => 'GET'],
    // Pay an advance: raise the case's next open instalment with finance now (case-type-declares-its-header-actions 2, pay-advance).
    ['name' => 'paymentSchedule#advance', 'url' => '/api/cases/{caseId}/payment-schedule/advance', 'verb' => 'POST'],
    // Record a finding on a case: a verdict its case type declares and the motivation (case-type-declares-its-header-actions 2, record-finding).
    ['name' => 'caseFinding#index', 'url' => '/api/cases/{caseId}/findings', 'verb' => 'GET'],
    ['name' => 'caseFinding#create', 'url' => '/api/cases/{caseId}/findings', 'verb' => 'POST'],
    // What follows a finding when its case type declares it: approval by the named role, then the letter (complaint-reply-letter).
    ['name' => 'caseFindingFollowUp#approve', 'url' => '/api/cases/{caseId}/findings/{findingId}/approve', 'verb' => 'POST'],
    ['name' => 'caseFindingFollowUp#letter', 'url' => '/api/cases/{caseId}/findings/{findingId}/letter', 'verb' => 'POST'],
    // The settlements of a case, reached through its applications and their executions (overview-cards-per-case-type).
    ['name' => 'settlement#forCase', 'url' => '/api/cases/{caseId}/settlements', 'verb' => 'GET'],
    // The executions of a case's grants with what the grant header actions need (grant-cases-from-application-to-settlement 1.2).
    ['name' => 'settlement#grantChain', 'url' => '/api/cases/{caseId}/grant-chain', 'verb' => 'GET'],
    // The interim reports and recoveries of a case's grants, for the accountability cards (grant-cases-from-application-to-settlement 1.1b).
    ['name' => 'settlement#accountability', 'url' => '/api/cases/{caseId}/grant-accountability', 'verb' => 'GET'],
    // A case's declared sessions and the ones it holds; plan one (complaints-are-a-case-type 2.3).
    ['name' => 'caseSession#index', 'url' => '/api/cases/{caseId}/sessions', 'verb' => 'GET'],
    ['name' => 'caseSession#create', 'url' => '/api/cases/{caseId}/sessions', 'verb' => 'POST'],
    // Record a session's minutes from the case (complaints-are-a-case-type 4.2, board DqComplaints "Verslag vastleggen").
    ['name' => 'caseSession#minutes', 'url' => '/api/cases/{caseId}/sessions/{sessionId}/minutes', 'verb' => 'POST'],
    // Waive a waivable session, and record a session's attendance (case-session-with-parties-and-minutes 2.3; replaces /api/bezwaar/hearings/{sessionId}/attendance).
    ['name' => 'caseSession#waive', 'url' => '/api/cases/{caseId}/sessions/waive', 'verb' => 'POST'],
    ['name' => 'caseSession#attendance', 'url' => '/api/cases/{caseId}/sessions/{sessionId}/attendance', 'verb' => 'POST'],
    // The scoring sheet of a case and the scoring of one submission with the case's formula (tenders-run-on-the-tender-case-type 3.2).
    // The evaluation matrix of a tender: per bid the average score per award criterion, the total and the rank (tenders 4.2, board DqTender).
    ['name' => 'scoring#matrix', 'url' => '/api/cases/{caseId}/scoring/matrix', 'verb' => 'GET'],
    ['name' => 'scoring#sheet', 'url' => '/api/cases/{caseId}/scoring', 'verb' => 'GET'],
    ['name' => 'scoring#score', 'url' => '/api/cases/{caseId}/scoring', 'verb' => 'POST'],
    ['name' => 'pipelinqContactMoment#contactMoments',      'url' => '/api/cases/{caseId}/pipelinq/contact-moments',                   'verb' => 'GET'],
    ['name' => 'pipelinqContactMoment#logContactMoment',    'url' => '/api/cases/{caseId}/pipelinq/contact-moments',                   'verb' => 'POST'],
    ['name' => 'pipelinqContactMoment#fileContactMoment',   'url' => '/api/cases/{caseId}/pipelinq/contact-moments/{momentId}/file',   'verb' => 'POST'],
    ['name' => 'pipelinqContactMoment#unfileContactMoment', 'url' => '/api/cases/{caseId}/pipelinq/contact-moments/{momentId}',        'verb' => 'DELETE'],
    ['name' => 'pipelinqCase#partyKinds',          'url' => '/api/cases/{caseId}/pipelinq/party-kinds',                       'verb' => 'GET'],
    ['name' => 'pipelinqCase#partyLanguage',       'url' => '/api/cases/{caseId}/pipelinq/parties/{partyId}/language',        'verb' => 'GET'],
    ['name' => 'pipelinqProgramme#programme',           'url' => '/api/cases/{caseId}/pipelinq/programme',                         'verb' => 'GET'],
    ['name' => 'pipelinqProgramme#linkProgramme',       'url' => '/api/cases/{caseId}/pipelinq/programme',                         'verb' => 'POST'],
    ['name' => 'pipelinqProgramme#programmeOptions',    'url' => '/api/pipelinq/programmes',                                       'verb' => 'GET'],
    ['name' => 'pipelinqCase#caseTypePartyKinds',  'url' => '/api/case-types/{caseTypeId}/pipelinq/party-kinds',              'verb' => 'GET'],
    ['name' => 'pipelinqCase#declarePartyKinds',   'url' => '/api/case-types/{caseTypeId}/pipelinq/party-kinds',              'verb' => 'PUT'],
        // The version chain (case-type-version-chain). The chain is keyed on a
        // case type; the other two are keyed on a CASE, because moving one
        // running case along the chain is a handler's act on their own work and
        // not an administrator's act on the catalogue.
        // #6041: a contract asks decidiq for its renewal or termination; the
        // contract waits under 'Decision needed' until decidiq's outcome comes back.
    ['name' => 'contractDecision#request',  'url' => '/api/contracts/{id}/decision-request', 'verb' => 'POST'],
    ['name' => 'caseVersion#chain',         'url' => '/api/case-types/{id}/chain',        'verb' => 'GET'],
        // Deprecate is a SERVER act, not a field write from the page: an
        // object-op merges its `values` verbatim, so the design's `@today`
        // would have been stored as that literal string in a date field.
    ['name' => 'caseVersion#deprecate',     'url' => '/api/case-types/{id}/deprecate',    'verb' => 'POST'],
    ['name' => 'caseVersion#options',       'url' => '/api/case/{caseId}/version-move',   'verb' => 'GET'],
    ['name' => 'caseVersion#moveToVersion', 'url' => '/api/case/{caseId}/version-move',   'verb' => 'POST'],
        // Rebinding a running case to a DIFFERENT case type (case-type-rebind).
        // Deliberately not folded into version-move: that act derives its
        // landing status by name across two versions of one type, and across
        // two types a name means nothing, so the mapping is asked for. The
        // permission route carries no case id on purpose: the manifest's
        // `visibleWhen` fetches a URL and compares one field, and the question
        // it asks is about the caller's group rather than about a case.
    ['name' => 'caseRebind#permission',     'url' => '/api/rebind/permission',            'verb' => 'GET'],
    ['name' => 'caseRebind#options',        'url' => '/api/case/{caseId}/rebind',         'verb' => 'GET'],
    ['name' => 'caseRebind#rebind',         'url' => '/api/case/{caseId}/rebind',         'verb' => 'POST'],

        // ── The family plan and its grounds (the-social-domain-plan-and-its-grounds)
        // Rows 5.18 and 14.1. The plan read answers the plan, its goals, its
        // interventions and whether it is due for review in ONE call: four
        // round trips would let the four halves of one screen come from four
        // moments. The lookup's guard is not a role, it is that a GROUND has
        // been chosen, and the service refuses without one before it reads
        // anything; `grounds` exists so the dialog offers the server's own list
        // rather than a second copy that can drift out of it.
    ['name' => 'sociaalDomeinPlan#plan',             'url' => '/api/family-plans/{planId}',                    'verb' => 'GET'],
    ['name' => 'sociaalDomeinPlan#planOfCase',       'url' => '/api/cases/{caseId}/family-plan',               'verb' => 'GET'],
    ['name' => 'sociaalDomeinPlan#saveGoal',         'url' => '/api/family-plans/{planId}/goals',              'verb' => 'POST'],
    ['name' => 'sociaalDomeinPlan#saveIntervention', 'url' => '/api/family-plans/{planId}/interventions',      'verb' => 'POST'],
    ['name' => 'sociaalDomeinPlan#recordReview',     'url' => '/api/family-plans/{planId}/reviews',            'verb' => 'POST'],
    ['name' => 'sociaalDomeinPlan#closeGoal',        'url' => '/api/family-plan-goals/{goalId}/close',         'verb' => 'POST'],
    ['name' => 'caseGoal#index',                     'url' => '/api/cases/{caseId}/goals',                     'verb' => 'GET'],
    ['name' => 'caseGoal#create',                    'url' => '/api/cases/{caseId}/goals',                     'verb' => 'POST'],
    ['name' => 'caseGoal#close',                     'url' => '/api/cases/{caseId}/goals/{goalId}/close',      'verb' => 'POST'],
    ['name' => 'sociaalDomeinPlan#grounds',          'url' => '/api/cross-domain/grounds',                     'verb' => 'GET'],
    ['name' => 'sociaalDomeinPlan#lookUp',           'url' => '/api/cross-domain/lookup',                      'verb' => 'POST'],
    ['name' => 'sociaalDomeinPlan#lookupsAbout',     'url' => '/api/cross-domain/lookups/{bsn}',               'verb' => 'GET'],
        // The household card on a social domain case (DqSocialDomain). Other domains are read only on a
        // chosen ground, logged, and kept in the reader's session.
    ['name' => 'householdCases#index',  'url' => '/api/cases/{caseId}/household-cases',        'verb' => 'GET'],
    ['name' => 'householdCases#lookUp', 'url' => '/api/cases/{caseId}/household-cases/lookup', 'verb' => 'POST'],

        // The OpenAPI document of dossiq's own API (ApiContract), public, served under /api/v1/ too.
    ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],

        // ── ZGW OpenAPI Discovery (zgw-openapi-publication) ─────────────
        // Literal routes registered before the ZGW {resource}-wildcard
        // blocks below so `openapi`/`openapi.yaml` segments are never
        // swallowed by a parameterized ZGW route.
    ['name' => 'zgwOpenApi#index', 'url' => '/api/zgw/openapi', 'verb' => 'GET'],
    ['name' => 'zgwOpenApi#spec', 'url' => '/api/zgw/{api}/openapi.yaml', 'verb' => 'GET'],

        // ── DRC (Documenten) ────────────────────────────────────────────
        // Special endpoints (must precede wildcard routes).
    ['name' => 'drcFile#download', 'url' => '/api/zgw/documenten/v1/enkelvoudiginformatieobjecten/{uuid}/download', 'verb' => 'GET'],
    ['name' => 'drcFile#lock', 'url' => '/api/zgw/documenten/v1/enkelvoudiginformatieobjecten/{uuid}/lock', 'verb' => 'POST'],
    ['name' => 'drcFile#unlock', 'url' => '/api/zgw/documenten/v1/enkelvoudiginformatieobjecten/{uuid}/unlock', 'verb' => 'POST'],
        // Bestandsdelen (chunked upload).
    ['name' => 'drcFile#uploadChunk', 'url' => '/api/zgw/documenten/v1/bestandsdelen/{uuid}', 'verb' => 'PUT'],
        // Audit trail.
    ['name' => 'drc#audittrailIndex', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}/audittrail', 'verb' => 'GET'],
    ['name' => 'drc#audittrailShow', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}/audittrail/{auditUuid}', 'verb' => 'GET'],
        // CRUD.
    ['name' => 'drc#index', 'url' => '/api/zgw/documenten/v1/{resource}', 'verb' => 'GET'],
    ['name' => 'drc#create', 'url' => '/api/zgw/documenten/v1/{resource}', 'verb' => 'POST'],
    ['name' => 'drc#show', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}', 'verb' => 'GET'],
    ['name' => 'drc#update', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}', 'verb' => 'PUT'],
    ['name' => 'drc#patch', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'drc#destroy', 'url' => '/api/zgw/documenten/v1/{resource}/{uuid}', 'verb' => 'DELETE'],

        // ── ZRC (Zaken) ─────────────────────────────────────────────────
        // Nested sub-resource routes (must precede wildcard routes).
    ['name' => 'zrcNested#zaakeigenschappenIndex', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen', 'verb' => 'GET'],
    ['name' => 'zrcNested#zaakeigenschappenCreate', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen', 'verb' => 'POST'],
    ['name' => 'zrcNested#zaakeigenschappenShow', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen/{uuid}', 'verb' => 'GET'],
    ['name' => 'zrcNested#zaakeigenschappenUpdate', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen/{uuid}', 'verb' => 'PUT'],
    ['name' => 'zrcNested#zaakeigenschappenPatch', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'zrcNested#zaakeigenschappenDestroy', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/zaakeigenschappen/{uuid}', 'verb' => 'DELETE'],
        // Zaakbesluiten sub-resource.
    ['name' => 'zrcNested#zaakbesluitenIndex', 'url' => '/api/zgw/zaken/v1/zaken/{zaakUuid}/besluiten', 'verb' => 'GET'],
        // Zoek endpoint.
    ['name' => 'zrc#zoek', 'url' => '/api/zgw/zaken/v1/zaken/_zoek', 'verb' => 'POST'],
        // Audit trail.
    ['name' => 'zrc#audittrailIndex', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}/audittrail', 'verb' => 'GET'],
    ['name' => 'zrc#audittrailShow', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}/audittrail/{auditUuid}', 'verb' => 'GET'],
        // CRUD.
    ['name' => 'zrc#index', 'url' => '/api/zgw/zaken/v1/{resource}', 'verb' => 'GET'],
    ['name' => 'zrc#create', 'url' => '/api/zgw/zaken/v1/{resource}', 'verb' => 'POST'],
    ['name' => 'zrc#show', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}', 'verb' => 'GET'],
    ['name' => 'zrc#update', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}', 'verb' => 'PUT'],
    ['name' => 'zrc#patch', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'zrc#destroy', 'url' => '/api/zgw/zaken/v1/{resource}/{uuid}', 'verb' => 'DELETE'],

        // ── ZTC (Catalogi) ──────────────────────────────────────────────
        // Publish endpoints (must precede wildcard routes).
    ['name' => 'ztcPublish#publishZaaktype', 'url' => '/api/zgw/catalogi/v1/zaaktypen/{uuid}/publish', 'verb' => 'POST'],
    ['name' => 'ztcPublish#publishBesluittype', 'url' => '/api/zgw/catalogi/v1/besluittypen/{uuid}/publish', 'verb' => 'POST'],
    ['name' => 'ztcPublish#publishInformatieobjecttype', 'url' => '/api/zgw/catalogi/v1/informatieobjecttypen/{uuid}/publish', 'verb' => 'POST'],
        // Audit trail.
    ['name' => 'ztc#audittrailIndex', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}/audittrail', 'verb' => 'GET'],
    ['name' => 'ztc#audittrailShow', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}/audittrail/{auditUuid}', 'verb' => 'GET'],
        // CRUD.
    ['name' => 'ztc#index', 'url' => '/api/zgw/catalogi/v1/{resource}', 'verb' => 'GET'],
    ['name' => 'ztc#create', 'url' => '/api/zgw/catalogi/v1/{resource}', 'verb' => 'POST'],
    ['name' => 'ztc#show', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}', 'verb' => 'GET'],
    ['name' => 'ztc#update', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}', 'verb' => 'PUT'],
    ['name' => 'ztc#patch', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'ztc#destroy', 'url' => '/api/zgw/catalogi/v1/{resource}/{uuid}', 'verb' => 'DELETE'],

        // ── BRC (Besluiten) ─────────────────────────────────────────────
        // Audit trail.
    ['name' => 'brc#audittrailIndex', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}/audittrail', 'verb' => 'GET'],
    ['name' => 'brc#audittrailShow', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}/audittrail/{auditUuid}', 'verb' => 'GET'],
        // CRUD.
    ['name' => 'brc#index', 'url' => '/api/zgw/besluiten/v1/{resource}', 'verb' => 'GET'],
    ['name' => 'brc#create', 'url' => '/api/zgw/besluiten/v1/{resource}', 'verb' => 'POST'],
    ['name' => 'brc#show', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}', 'verb' => 'GET'],
    ['name' => 'brc#update', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}', 'verb' => 'PUT'],
    ['name' => 'brc#patch', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'brc#destroy', 'url' => '/api/zgw/besluiten/v1/{resource}/{uuid}', 'verb' => 'DELETE'],

        // ── AC (Autorisaties) ───────────────────────────────────────────
    ['name' => 'ac#index', 'url' => '/api/zgw/autorisaties/v1/applicaties', 'verb' => 'GET'],
    ['name' => 'ac#create', 'url' => '/api/zgw/autorisaties/v1/applicaties', 'verb' => 'POST'],
    ['name' => 'ac#show', 'url' => '/api/zgw/autorisaties/v1/applicaties/{uuid}', 'verb' => 'GET'],
    ['name' => 'ac#update', 'url' => '/api/zgw/autorisaties/v1/applicaties/{uuid}', 'verb' => 'PUT'],
    ['name' => 'ac#patch', 'url' => '/api/zgw/autorisaties/v1/applicaties/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'ac#destroy', 'url' => '/api/zgw/autorisaties/v1/applicaties/{uuid}', 'verb' => 'DELETE'],

        // ── NRC (Notificaties) ──────────────────────────────────────────
        // Notificaties webhook endpoint.
    ['name' => 'nrc#notificatieCreate', 'url' => '/api/zgw/notificaties/v1/notificaties', 'verb' => 'POST'],
        // Audit trail.
    ['name' => 'nrc#audittrailIndex', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}/audittrail', 'verb' => 'GET'],
    ['name' => 'nrc#audittrailShow', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}/audittrail/{auditUuid}', 'verb' => 'GET'],
        // CRUD.
    ['name' => 'nrc#index', 'url' => '/api/zgw/notificaties/v1/{resource}', 'verb' => 'GET'],
    ['name' => 'nrc#create', 'url' => '/api/zgw/notificaties/v1/{resource}', 'verb' => 'POST'],
    ['name' => 'nrc#show', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}', 'verb' => 'GET'],
    ['name' => 'nrc#update', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}', 'verb' => 'PUT'],
    ['name' => 'nrc#patch', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}', 'verb' => 'PATCH'],
    ['name' => 'nrc#destroy', 'url' => '/api/zgw/notificaties/v1/{resource}/{uuid}', 'verb' => 'DELETE'],

        // GIS / cases-on-map: the multi-object overview is served by
        // OpenRegister's page-level maps-overview surface (OR #154) — RBAC-scoped
        // marker points at /apps/openregister/api/integrations/maps/overviews/...
        // Dossiq's bespoke GIS-proxy / WMS-WFS-proxy / WFS-export / WFS-XML /
        // map-layer-CRUD / cases-geo routes were removed with that migration
        // (issue #112, ADR-022). PDOK address resolution is owned separately by
        // the migrate-pdok-to-openconnector change.
        // The BAG lookup routes (/api/external/bag/*) were removed: nothing called
        // them (change bag-routes-retired).

        // ── BRK (Basisregistratie Kadaster) lookup (brk-woz-register-adapters) ──
        // Authoritative parcel/ownership-reference lookup, dormant by default
        // (integration.brk.mode) — see
        // openspec/changes/archive/2026-07-14-brk-woz-register-adapters/design.md.
        // Whether a saved location is checked against the BAG: on, off or
        // unavailable (bag-location-save-validation, dossiq#6055).
    ['name' => 'locationBagCheck#state', 'url' => '/api/locations/bag-check', 'verb' => 'GET'],
    ['name' => 'brk#parcel', 'url' => '/api/external/brk/parcel', 'verb' => 'GET'],
    ['name' => 'brk#object', 'url' => '/api/external/brk/parcel/{id}', 'verb' => 'GET'],

        // ── WOZ (Waardering Onroerende Zaken) lookup (brk-woz-register-adapters) ──
        // Authoritative property-valuation lookup, dormant by default
        // (integration.woz.mode). Deliberately NOT bound to the public
        // WOZ-waardeloket, which has no programmatic API — see
        // openspec/changes/archive/2026-07-14-brk-woz-register-adapters/design.md Decision 2.
    ['name' => 'woz#value', 'url' => '/api/external/woz/value', 'verb' => 'GET'],
    ['name' => 'woz#object', 'url' => '/api/external/woz/value/{wozobjectnummer}', 'verb' => 'GET'],

        // ── StUF (Standaard Uitwisselings Formaat) ──────────────────────
        // Admin REST for the outbound StUF-ZKN gateway. Integriq owns the wire:
        // a zaaksysteem posts provider requests to integriq's
        // /api/stuf-zkn/provider/{sourceId}/cases and /persons, and confirmations
        // to integriq's /api/stuf-zkn/confirmations.
    ['name' => 'stuf#endpoints', 'url' => '/api/stuf/endpoints', 'verb' => 'GET'],
    ['name' => 'stuf#messages',  'url' => '/api/stuf/messages',  'verb' => 'GET'],
    ['name' => 'stuf#outbound',  'url' => '/api/stuf/outbound',  'verb' => 'POST'],

        // Doorlooptijd (throughput-time) dashboard metrics.
    ['name' => 'doorlooptijd#metrics', 'url' => '/api/doorlooptijd/metrics', 'verb' => 'GET'],

        // Process mining bottleneck report — dwell-time, bottleneck ranking,
        // transition matrix + rework detection, throughput trend.
    ['name' => 'processMining#report', 'url' => '/api/reports/process-mining', 'verb' => 'GET'],
        // Processing-time report: target compliance, distribution, trend,
        // throughput, records at risk and the per-type breakdown.
    ['name' => 'processingTimeReport#show', 'url' => '/api/reports/processing-time', 'verb' => 'GET'],

        // Sub-case parent-child relations (the Dutch /deelzaken paths are the published API).
    ['name' => 'sub_case#counts',   'url' => '/api/deelzaken/counts',                'verb' => 'GET'],
    ['name' => 'sub_case#validate', 'url' => '/api/deelzaken/validate',              'verb' => 'POST'],
    ['name' => 'sub_case#create',   'url' => '/api/deelzaken',                       'verb' => 'POST'],
    ['name' => 'sub_case#list',     'url' => '/api/deelzaken/{caseId}/children',     'verb' => 'GET'],
    ['name' => 'sub_case#parent',   'url' => '/api/deelzaken/{caseId}/parent',       'verb' => 'GET'],
    ['name' => 'sub_case#unlink',   'url' => '/api/deelzaken/{caseId}/unlink',       'verb' => 'POST'],

        // Related-case linking — typed peer relations (relevanteAndereZaken).
    ['name' => 'caseRelation#list',    'url' => '/api/cases/{caseId}/relations',                          'verb' => 'GET'],
    ['name' => 'caseRelation#create',  'url' => '/api/cases/{caseId}/relations',                          'verb' => 'POST'],
    ['name' => 'caseRelation#start',   'url' => '/api/cases/{caseId}/related-case',                       'verb' => 'POST'],
    ['name' => 'caseRelatedFacts#index', 'url' => '/api/cases/{caseId}/related-facts',                      'verb' => 'GET'],
        // The case's latest multidisciplinary meeting, as the Case meeting tab draws it (DqSocialDomain).
    ['name' => 'caseMeeting#show',       'url' => '/api/cases/{caseId}/case-meeting',                       'verb' => 'GET'],
        // {aardRelatie} bound nothing: the method signs $natureRelationship. HTTP 400.
    ['name' => 'caseRelation#destroy', 'url' => '/api/cases/{caseId}/relations/{targetId}/{natureRelationship}', 'verb' => 'DELETE'],
        // Linked case with a role (C11, ADR-118): the roles a case type declares, linking with one, and the configured outcome cascades.
    ['name' => 'caseLink#roles',   'url' => '/api/cases/{caseId}/links',                 'verb' => 'GET'],
    ['name' => 'caseLink#link',    'url' => '/api/cases/{caseId}/links/{role}',          'verb' => 'POST'],
    ['name' => 'caseLink#cascade', 'url' => '/api/links/cascades/{name}/{targetId}',     'verb' => 'POST'],
        // Live conversation on the case — Talk rooms, captures and the major declaration.
    ['name' => 'caseConversation#availability',       'url' => '/api/conversations/availability',        'verb' => 'GET'],
    ['name' => 'caseConversation#start',              'url' => '/api/cases/{caseId}/conversations',      'verb' => 'POST'],
    ['name' => 'caseConversation#end',                'url' => '/api/cases/{caseId}/conversations/end',  'verb' => 'POST'],
    ['name' => 'caseConversation#capture',            'url' => '/api/cases/{caseId}/captures',           'verb' => 'POST'],
    ['name' => 'caseConversation#declareMajor',       'url' => '/api/cases/{caseId}/major',              'verb' => 'POST'],
    ['name' => 'caseConversation#closeMajorChannel',  'url' => '/api/cases/{caseId}/major/channel',      'verb' => 'DELETE'],

        // Dashboard KPI aggregation endpoint.
    ['name' => 'kpi#index', 'url' => '/api/dashboard/kpis', 'verb' => 'GET'],
        // Which declared widgets this reader is shown (widget-roles-declared).
        // Read by the `visibleWhen` on each declared widget, which fetches it
        // and takes `visible.<widgetId>` out of the answer. It is the LAYOUT
        // half: the data is already withheld by DashboardWidgetScope and by the
        // endpoints behind the other thirteen widgets.
    ['name' => 'widgetVisibility#index', 'url' => '/api/dashboard/widget-visibility', 'verb' => 'GET'],

        // Intelligent work-queue: urgency-scored personal queue + coordinator workload.
    ['name' => 'workQueue#index',    'url' => '/api/work-queue',          'verb' => 'GET'],
    ['name' => 'workQueue#workload', 'url' => '/api/work-queue/workload', 'verb' => 'GET'],
    ['name' => 'workQueueSources#index', 'url' => '/api/work-queue/sources', 'verb' => 'GET'],

        // One personal queue, fed by the declared sources (one-personal-queue).
        // Nothing here takes a user id: every endpoint answers for the caller.
    ['name' => 'personalQueue#index',              'url' => '/api/personal-queue',                   'verb' => 'GET'],
    ['name' => 'endOfDay#show',                     'url' => '/api/personal-queue/end-of-day',        'verb' => 'GET'],
    ['name' => 'personalQueue#setGrouping',        'url' => '/api/personal-queue/grouping',          'verb' => 'POST'],
    ['name' => 'personalQueue#hideGroup',          'url' => '/api/personal-queue/groups/{group}/hide', 'verb' => 'POST'],
    ['name' => 'personalQueue#showGroup',          'url' => '/api/personal-queue/groups/{group}/show', 'verb' => 'POST'],
    ['name' => 'personalQueue#planItem',           'url' => '/api/personal-queue/planned-items',     'verb' => 'POST'],
    ['name' => 'plannedItemDefaults#show',        'url' => '/api/personal-queue/planned-items/defaults', 'verb' => 'GET'],
    ['name' => 'personalQueue#digestSettings',     'url' => '/api/personal-queue/digest',            'verb' => 'GET'],
    ['name' => 'personalQueue#saveDigestSettings', 'url' => '/api/personal-queue/digest',            'verb' => 'POST'],
    ['name' => 'personalQueue#stage',              'url' => '/api/personal-queue/stages/{caseId}',   'verb' => 'GET'],
    ['name' => 'personalQueue#setStage',           'url' => '/api/personal-queue/stages/{caseId}',   'verb' => 'POST'],

        // PWA assets (must precede the catch-all /{path} shell route below).
    ['name' => 'dashboard#serviceWorker', 'url' => '/service-worker.js',           'verb' => 'GET'],
    ['name' => 'dashboard#webManifest',   'url' => '/manifest.webmanifest',        'verb' => 'GET'],
    // The files browser's actions, fetched by the bundle on an object's page.
    ['name' => 'dashboard#filesSurfaces', 'url' => '/files-surfaces',              'verb' => 'GET'],


        // ── Advice Management (adviesAanvraag) ──────────────────────────
        // CRUD is handled by the manifest renderer via OpenRegister. Only
        // workflow operations live on this controller.
    ['name' => 'advice#transitionStatus',  'url' => '/api/advice/{id}/transition', 'verb' => 'POST'],
    ['name' => 'advice#dispatchReminder',  'url' => '/api/advice/{id}/remind',     'verb' => 'POST'],

        // ── Notes @mention notifications (ncvue-w2-leaves-adoption) ─────
        // Note storage/CRUD is owned entirely by the OpenRegister notes
        // integration leaf (nc-vue CnNotesTab). This is the only
        // dossiq-side side-effect: turning a saved note's @mention
        // tokens into real Nextcloud notifications.
    ['name' => 'notes#mention', 'url' => '/api/notes/mention', 'verb' => 'POST'],

        // ── Workflow Definitions (workflowTemplate) ─────────────────────
        // CRUD on workflowTemplate is served by the manifest renderer +
        // OpenRegister auto-routing (/api/objects/<register>/<schema>).
        // Only the lifecycle transitions and the read-only consumer
        // contract live on this controller.
    ['name' => 'workflowDefinition#publish',           'url' => '/api/workflow-definitions/{id}/publish',         'verb' => 'POST'],
    ['name' => 'workflowDefinition#deprecate',         'url' => '/api/workflow-definitions/{id}/deprecate',       'verb' => 'POST'],
    ['name' => 'workflowDefinition#cloneDefinition',   'url' => '/api/workflow-definitions/{id}/clone',           'verb' => 'POST'],
    ['name' => 'workflowDefinition#active',            'url' => '/api/workflow-definitions/active/{caseTypeId}',  'verb' => 'GET'],
    ['name' => 'workflowDefinition#forCase',           'url' => '/api/workflow-definitions/for-case/{caseId}',    'verb' => 'GET'],

        // ── Status Transition Engine ────────────────────────────────────
        // Single write-path for case.status. CRUD on statusRecord is rendered
        // by the manifest (/settings/status-records). Action-style endpoints
        // live here because guard evaluation + side-effect dispatch are
        // non-CRUD engine logic.
    ['name' => 'statusTransition#available', 'url' => '/api/case/{caseId}/available-transitions', 'verb' => 'GET'],
    ['name' => 'statusTransition#execute',   'url' => '/api/case/{caseId}/transition',            'verb' => 'POST'],
    ['name' => 'statusTransition#freeform',  'url' => '/api/case/{caseId}/transition-freeform',   'verb' => 'POST'],
    ['name' => 'statusTransition#history',   'url' => '/api/case/{caseId}/transition-history',    'verb' => 'GET'],

        // The gestures that change a case without changing its status:
        // opschorten (Awb 4:5), hervatten, verlengen (Awb 4:14) and heropenen.
        // They sit beside the transition engine because they share its subject
        // and its guards, and the `lifecycle` read is what tells the case page
        // which of them are honest to offer on this case.
    ['name' => 'caseLifecycle#state',   'url' => '/api/case/{caseId}/lifecycle', 'verb' => 'GET'],
    ['name' => 'caseLifecycle#suspend', 'url' => '/api/case/{caseId}/suspend',   'verb' => 'POST'],
    ['name' => 'caseLifecycle#resume',  'url' => '/api/case/{caseId}/resume',    'verb' => 'POST'],
    ['name' => 'caseLifecycle#extend',  'url' => '/api/case/{caseId}/extend',    'verb' => 'POST'],
    ['name' => 'caseLifecycle#reopen',  'url' => '/api/case/{caseId}/reopen',    'verb' => 'POST'],
    ['name' => 'caseLifecycle#delete',  'url' => '/api/case/{caseId}/delete',    'verb' => 'POST'],

        // The acts on the case itself (lifecycle-acts-on-the-case). Ending is
        // four acts with four archival consequences rather than one verb; hold
        // parks the work without touching any statutory term; a draft binds no
        // term until it is promoted; and incompleteness is recorded rather
        // than refused at intake. `acts` is the read the one menu is drawn
        // from: it lists every act INCLUDING the ones this handler may not
        // perform, with the sentence naming the role, because an act that is
        // simply absent teaches nobody why.
    ['name' => 'caseActs#acts',           'url' => '/api/case/{caseId}/acts',           'verb' => 'GET'],
    ['name' => 'caseActs#archiveReadiness', 'url' => '/api/case/{caseId}/archive/readiness', 'verb' => 'GET'],
        // Decision outcomes on the case: start the decidiq walk a gated act
        // waits for, and link its decision id to the case.
    ['name' => 'caseApproval#raise',      'url' => '/api/case/{caseId}/approvals/{act}', 'verb' => 'POST'],
    ['name' => 'caseActs#finish',         'url' => '/api/case/{caseId}/finish',         'verb' => 'POST'],
    ['name' => 'caseActs#abort',          'url' => '/api/case/{caseId}/abort',          'verb' => 'POST'],
    ['name' => 'caseArchive#archive',     'url' => '/api/case/{caseId}/archive',        'verb' => 'POST'],
    ['name' => 'caseArchive#unarchive',   'url' => '/api/case/{caseId}/unarchive',      'verb' => 'POST'],
    ['name' => 'caseActs#hold',           'url' => '/api/case/{caseId}/hold',           'verb' => 'POST'],
    ['name' => 'caseActs#releaseHold',    'url' => '/api/case/{caseId}/release-hold',   'verb' => 'POST'],
    ['name' => 'caseActs#draft',          'url' => '/api/case/{caseId}/draft',          'verb' => 'POST'],
    ['name' => 'caseActs#promote',        'url' => '/api/case/{caseId}/promote',        'verb' => 'POST'],
    ['name' => 'caseActs#incompleteness', 'url' => '/api/case/{caseId}/incompleteness', 'verb' => 'POST'],

    // Cases are archival (REQ-CM-90): the deleted lens, the restore and the
    // destroy left with cases-are-archival-no-delete task 4.1, once no instance
    // held a soft-deleted case. The two retention clocks read a live case.
    ['name' => 'caseChanges#index',              'url' => '/api/cases/changes',                     'verb' => 'GET'],
    ['name' => 'retentionClocks#clocks',         'url' => '/api/case/{caseId}/retention-clocks',    'verb' => 'GET'],

        // Claim and release (case-claim-action, row 2.4). Who holds a case is
        // one field, and OpenRegister would take that write straight from the
        // browser; what the browser cannot do is refuse a claim on a case
        // somebody else took a second earlier. So the read-compare-write lives
        // here, beside the other gestures over the same subject. All three are
        // literal segments after `{caseId}`, so none collides with the
        // lifecycle, transition or actions routes around them.
    ['name' => 'caseAssignment#state',   'url' => '/api/case/{caseId}/assignment', 'verb' => 'GET'],
    ['name' => 'caseAssignment#claim',   'url' => '/api/case/{caseId}/claim',      'verb' => 'POST'],
    ['name' => 'caseAssignment#release', 'url' => '/api/case/{caseId}/release',    'verb' => 'POST'],

        // Merging two cases into one (case-merge, row 2.23). The merge itself
        // is OpenRegister's; what lives here is the refusal, because whether a
        // case may be merged away is a case management rule and the browser
        // hiding the action is not a refusal.
    ['name' => 'caseMerge#merge',        'url' => '/api/case/{caseId}/merge',      'verb' => 'POST'],

        // The public "track your case" link of a case that was merged away.
        // OpenRegister's own token endpoint answers with the case the token
        // names; this one follows `mergedInto` and answers with the case the
        // request became part of, under the same public-group read.
    ['name' => 'publicCaseSurvivor#survivor', 'url' => '/api/public/case-tokens/{token}/survivor', 'verb' => 'GET', 'requirements' => ['token' => '[^/]+']],

        // The two answers to a followed term move (dependent-term-follows-
        // predecessor, row Q3.21). The days are on the task, not in the body,
        // so neither endpoint takes one.
    ['name' => 'caseTermFollow#accept',  'url' => '/api/case/{caseId}/term-follow/{taskId}/accept',  'verb' => 'POST'],
    ['name' => 'caseTermFollow#decline', 'url' => '/api/case/{caseId}/term-follow/{taskId}/decline', 'verb' => 'POST'],

        // The Awb 4:3a acknowledgement of receipt (ontvangstbevestiging). One
        // read that answers "did we confirm receipt, when, to whom and by
        // which channel", and one write for the case an acknowledgement never
        // reached, where a person confirmed it by post and the case has to
        // record who said so. Both are literal segments after `{caseId}`, so
        // neither collides with the lifecycle, claim or actions routes around
        // them.
    ['name' => 'acknowledgement#duty',      'url' => '/api/case/{caseId}/acknowledgement',     'verb' => 'GET'],
    ['name' => 'acknowledgement#recordMet', 'url' => '/api/case/{caseId}/acknowledgement/met', 'verb' => 'POST'],

        // The attention flag a person raises and clears
        // (markers-and-assessments-on-the-case, row 2.36). Both writes go
        // through here rather than through an object patch, because the rule
        // is that neither act happens without a written reason and that
        // clearing appends rather than deleting. A browser writing the case
        // directly could skip the first and lose the second. The risk
        // assessment and the marker set get no route: the first is guarded by
        // a declaration on the property, the second is derived into the save,
        // and both arrive with the case the page already read.
    ['name' => 'caseAttention#state', 'url' => '/api/case/{caseId}/attention',       'verb' => 'GET'],
    ['name' => 'caseAttention#raise', 'url' => '/api/case/{caseId}/attention/raise', 'verb' => 'POST'],
    ['name' => 'caseAttention#clear', 'url' => '/api/case/{caseId}/attention/clear', 'verb' => 'POST'],

        // The Actions menu's non-lifecycle gestures (case-actions-menu):
        // copy this case, start a flow its type allows, and plan a follow-up
        // case for a later date — once, or as a series that comes round again
        // (planned-case-series). `startable-flows` and `planned` are the two
        // reads the case page needs to offer the others honestly, so a
        // handler is never shown a Start list the type does not allow or a
        // planned row that has already become an ordinary case. All of them are
        // literal segments after `{caseId}`, so none collides with the
        // lifecycle or transition routes above. `stop` sits under `planned/`
        // with the series uuid between them, because stopping a series is an
        // act on one planned row rather than on the case.
    ['name' => 'caseActions#copy',           'url' => '/api/case/{caseId}/copy',            'verb' => 'POST'],
    ['name' => 'caseActions#startableFlows', 'url' => '/api/case/{caseId}/startable-flows', 'verb' => 'GET'],
    ['name' => 'caseActions#plan',           'url' => '/api/case/{caseId}/plan',            'verb' => 'POST'],
    ['name' => 'caseActions#planned',        'url' => '/api/case/{caseId}/planned',         'verb' => 'GET'],
    ['name' => 'caseActions#stopSeries',     'url' => '/api/case/{caseId}/planned/{flowId}/stop', 'verb' => 'POST'],

        // The task as a first-class record (task-as-a-first-class-record).
        // Completing, claiming and attaching happen where the handler already
        // is, so none of these takes anybody to a task page. The two `/api/
        // case-tasks/` routes carry only a task uuid: the case they guard is
        // read FROM the task, because a caseId beside a taskId would be two
        // claims about the same relationship and the wrong one could be used
        // to reach a task on a case the caller may not see. The attachment
        // routes do name the case, because holding a file is an act on the
        // case's own record of work in progress. The always-available acts
        // are NOT a route of their own: they ride on `caseActs#acts` above,
        // so "what may I do right now" is one endpoint feeding one menu.
    ['name' => 'caseTask#capabilities', 'url' => '/api/case-tasks/capabilities',         'verb' => 'GET'],
    // admin-inspect-entry: the Inspect action's visibleWhen predicate. The
    // manifest action vocabulary has no adminOnly, and only the endpoint mode
    // of visibleWhen can ask about the READER rather than the record.
    ['name' => 'inspect#availability', 'url' => '/api/inspect/availability', 'verb' => 'GET'],
    ['name' => 'caseTask#complete',     'url' => '/api/case-tasks/{taskId}/complete',    'verb' => 'POST'],
    ['name' => 'caseTask#claim',        'url' => '/api/case-tasks/{taskId}/claim',       'verb' => 'POST'],
    ['name' => 'caseTaskCancel#cancel', 'url' => '/api/case-tasks/{taskId}/cancel',      'verb' => 'POST'],
    ['name' => 'caseTask#attach',       'url' => '/api/case/{caseId}/tasks/{taskId}/attachments', 'verb' => 'POST'],
    ['name' => 'caseTask#detach',       'url' => '/api/case/{caseId}/tasks/{taskId}/attachments/{fileId}', 'verb' => 'DELETE'],

        // Bulk acts on cases (bulk-actions-report-progress). ONE route: the act
        // is handed to OpenRegister's job, which owns the record, the
        // rehearsal, the progress, the per-row outcome, the cancel and the
        // retry. Those are read from OpenRegister's own `/api/bulk-jobs/...`
        // routes and are deliberately NOT proxied here: a proxy would be a
        // second job model that can disagree with the first.
        //
        // The two `bulk-transition` routes this replaces looped in dossiq.
    ['name' => 'bulkJobHandoff#create', 'url' => '/api/cases/bulk-jobs', 'verb' => 'POST'],
        // The anonymised variant of the list export (social-domain-consent-and-safeguards, REQ-SDC-ANON-01).
    ['name' => 'caseAnonymisedExport#export', 'url' => '/api/cases/anonymised-export', 'verb' => 'POST'],
        // Withdraw a consent recorded on the case: the Consents card's row action (REQ-SDC-CONSENT-01, board DqSocialDomain).
    ['name' => 'caseConsent#withdraw', 'url' => '/api/cases/{caseId}/consents/{consentId}/withdraw', 'verb' => 'POST'],

        // The tenant CRUD + lifecycle routes retired with the tenant admin store
        // (tenancy-onto-openregister-organisation 6.9): a tenant is an OpenRegister
        // Organisation, administered through OpenRegister's organisation endpoints.

        // SaaS metered billing (chain member 10) — aggregate usage + run Shillinq
        // invoicing. Same URLs as before; billing stays in dossiq (decision 2b).
    ['name' => 'tenantBilling#overview', 'url' => '/api/saas/tenants/{tenantId}/billing-overview', 'verb' => 'GET'],
    ['name' => 'tenantBilling#summary', 'url' => '/api/saas/tenants/{tenantId}/billing/{month}',     'verb' => 'GET'],
    ['name' => 'tenantBilling#run',     'url' => '/api/saas/tenants/{tenantId}/billing/{month}/run', 'verb' => 'POST'],

        // SaaS onboarding (chain member 07) — checklist init/progress/complete + go-live activation.
    ['name' => 'tenantOnboarding#initialise', 'url' => '/api/saas/tenants/{tenantId}/onboarding/initialise',     'verb' => 'POST'],
    ['name' => 'tenantOnboarding#progress',   'url' => '/api/saas/tenants/{tenantId}/onboarding/progress',       'verb' => 'GET'],
    ['name' => 'tenantOnboarding#complete',   'url' => '/api/saas/tenants/{tenantId}/onboarding/{step}/complete', 'verb' => 'POST'],
    ['name' => 'tenantOnboarding#activate',   'url' => '/api/saas/tenants/{tenantId}/onboarding/activate',       'verb' => 'POST'],

        // ── Appointment Scheduling (afsprakenbeheer) ────────────────────
        // Specific endpoints (must precede wildcard {appointmentId} routes).
    ['name' => 'appointment#timeslots', 'url' => '/api/appointments/timeslots',                'verb' => 'GET'],
    ['name' => 'appointment#noShow',    'url' => '/api/appointments/{appointmentId}/no-show',  'verb' => 'POST'],
        // CRUD.
    ['name' => 'appointment#index',     'url' => '/api/appointments',                          'verb' => 'GET'],
    ['name' => 'appointment#create',    'url' => '/api/appointments',                          'verb' => 'POST'],
    ['name' => 'appointment#cancel',    'url' => '/api/appointments/{appointmentId}',          'verb' => 'DELETE'],
        // Public (citizen self-service via token).
    ['name' => 'publicAppointment#view',   'url' => '/api/public/appointment/{token}',         'verb' => 'GET'],
    ['name' => 'publicAppointment#cancel', 'url' => '/api/public/appointment/{token}/cancel',  'verb' => 'POST'],

        // Case sharing & collaboration — domain endpoints only.
        // Public "track your case" token links are minted/revoked through
        // OpenRegister's shares integration leaf (ADR-022): createShare
        // delegates to the leaf's case-token surface; revokeShare delegates
        // to the leaf revoke. Partner-organisation handover + case transfer
        // stay in-app (zaak-domain). CRUD over the partner/transfer schemas
        // is served by the OpenRegister manifest renderer.
        //
        // The bespoke dossiq public-share controller + its token routes
        // (/api/public/share/*, /api/public/status/*) were REMOVED: the
        // citizen-facing public case-status page now resolves anonymously
        // through OR's `#[PublicPage]` endpoint
        // `GET /apps/openregister/api/public/case-tokens/{token}` — an
        // audited, RBAC-respecting surface (only public-group-readable
        // fields), not a hand-maintained dossiq auth surface.
        //
        // A public case link is now an OpenRegister access link (#3817).
        // caseSharing#createShare mints it, beside the partner and federated
        // ways of sharing a case, because that is the choice between them.
        // Everything done to a link that already exists lives on
        // caseAccessLink: reading the links on a case with the state of each,
        // switching one off and back on, showing the handler what its holder
        // reads, and revoking it. OpenRegister revokes a link only for the
        // colleague who minted it, so a refusal is reported, never swallowed.
    ['name' => 'caseSharing#createShare',      'url' => '/api/shares',                   'verb' => 'POST'],
    ['name' => 'caseSharing#revokeShare',      'url' => '/api/shares/{shareId}',         'verb' => 'DELETE'],
    ['name' => 'caseAccessLink#index',         'url' => '/api/access-links/case/{caseId}',   'verb' => 'GET'],
        // Every share of a case outside the organisation, and revoking one (case read access, the share must be the case's).
    ['name' => 'caseShare#index',              'url' => '/api/cases/{caseId}/shares',        'verb' => 'GET'],
    ['name' => 'caseShare#destroy',            'url' => '/api/cases/{caseId}/shares/{shareId}', 'verb' => 'DELETE'],
    ['name' => 'caseAccessLink#preview',       'url' => '/api/access-links/{linkId}/preview', 'verb' => 'GET'],
    ['name' => 'caseAccessLink#pause',         'url' => '/api/access-links/{linkId}',    'verb' => 'PUT'],
    ['name' => 'caseAccessLink#revoke',        'url' => '/api/access-links/{linkId}',    'verb' => 'DELETE'],
    ['name' => 'caseSharing#initiateTransfer', 'url' => '/api/transfers',                'verb' => 'POST'],
    ['name' => 'caseSharing#handleTransfer',   'url' => '/api/transfers/{transferId}',   'verb' => 'PUT'],

        // Federated (cross-instance) case collaboration (federated-case-collaboration).
        // Local session endpoints — case-access RBAC enforced in the controller.
    ['name' => 'caseFederation#createFederatedShare', 'url' => '/api/federation/shares',                            'verb' => 'POST'],
    ['name' => 'caseFederation#revokeFederatedShare', 'url' => '/api/federation/shares/{shareId}',                  'verb' => 'DELETE'],
    ['name' => 'caseFederation#postActivity',         'url' => '/api/federation/activity/{federatedShareId}',       'verb' => 'POST'],
    ['name' => 'caseFederation#listActivity',         'url' => '/api/federation/activity/{federatedShareId}',       'verb' => 'GET'],
        // Public (remote-instance) endpoints — authenticated via the OR-minted
        // scoped bearer token, NOT a local session (the caller is another
        // Nextcloud instance). See design.md §1/§4.
    ['name' => 'caseFederation#handleFederatedTransfer', 'url' => '/api/public/federation/transfers/{shareToken}/{transferId}',      'verb' => 'PUT'],
    ['name' => 'caseFederation#postRemoteActivity',      'url' => '/api/public/federation/activity/{shareToken}/{federatedShareId}', 'verb' => 'POST'],
    ['name' => 'caseFederation#listRemoteActivity',      'url' => '/api/public/federation/activity/{shareToken}/{federatedShareId}', 'verb' => 'GET'],

        // Role-based routing engine action — manual recompute of step assignees.
        // CRUD of routing rules themselves lives on workflowTemplate (manifest).
    // The purpose a reader states before a case with special categories of personal data opens (case-access-purpose).
    ['name' => 'caseAccessPurpose#record', 'url' => '/api/cases/{id}/access-purpose', 'verb' => 'POST'],
    // Whether the reader must state a purpose: the case's own handler opens it without one (access-purpose-handler).
    ['name' => 'caseAccessPurpose#check', 'url' => '/api/cases/{id}/access-purpose', 'verb' => 'GET'],
    ['name' => 'routing#reroute', 'url' => '/api/cases/{id}/reroute', 'verb' => 'POST'],
        // Route a case to one person by a rule; arms the rule's take-back window.
    ['name' => 'routing#route', 'url' => '/api/cases/{id}/route', 'verb' => 'POST'],

        // ── VTH Module: checklist results, advice, LHS lookup ─
        // A DSO verzoek has no route here: integriq receives it and
        // VergunningaanvraagCreatedListener makes the case (one path).
        // @spec openspec/specs/vth-dso-integration/spec.md
        // @spec openspec/changes/vth-module/tasks.md#task-8
    ['name' => 'lhs#lookup',          'url' => '/api/vth/lhs/lookup', 'verb' => 'GET'],

        // LHS engine actions — matrix lookup + inspector override.
        // CRUD of matrices and recommendations lives on lhsMatrix/lhsRecommendation (manifest).
    ['name' => 'lhs#recommend', 'url' => '/api/lhs/recommend', 'verb' => 'POST'],
    ['name' => 'lhs#override',  'url' => '/api/lhs/override',  'verb' => 'POST'],

        // The advice page's card "The violation": the inspection plus whether it is legalised (dossiq#6065).
        // @spec openspec/specs/enforcement-lhs/spec.md#requirement-the-violation-says-whether-it-is-legalised
    ['name' => 'violationFacts#show', 'url' => '/api/lhs/recommendations/{id}/violation', 'verb' => 'GET'],

        // Advice from the decision table a case type names (REQ-LHS-CASE-01): ask on a case, then accept or deviate with a reason.
        // @spec openspec/specs/enforcement-lhs/spec.md
    ['name' => 'decisionAdvice#form',      'url' => '/api/decision-advice/case/{caseId}/form', 'verb' => 'GET'],
    ['name' => 'decisionAdvice#recommend', 'url' => '/api/decision-advice/recommend', 'verb' => 'POST'],
    ['name' => 'decisionAdvice#override',  'url' => '/api/decision-advice/override',  'verb' => 'POST'],

        // Checklist templates (admin).
    ['name' => 'checklistTemplate#index',   'url' => '/api/checklists',       'verb' => 'GET'],
    ['name' => 'checklistTemplate#create',  'url' => '/api/checklists',       'verb' => 'POST'],
    ['name' => 'checklistTemplate#update',  'url' => '/api/checklists/{id}',  'verb' => 'PUT'],
    ['name' => 'checklistTemplate#destroy', 'url' => '/api/checklists/{id}',  'verb' => 'DELETE'],
        // deprecated alias: /api/checklists[/{id}], remove after the next major.
        // Each alias has its own method: AppHost Routes::standard() rejects a
        // duplicate route name and ignores `postfix`.
    ['name' => 'checklistTemplate#indexLegacyPath',   'url' => '/api/vth/checklists',      'verb' => 'GET'],
    ['name' => 'checklistTemplate#createLegacyPath',  'url' => '/api/vth/checklists',      'verb' => 'POST'],
    ['name' => 'checklistTemplate#updateLegacyPath',  'url' => '/api/vth/checklists/{id}', 'verb' => 'PUT'],
    ['name' => 'checklistTemplate#destroyLegacyPath', 'url' => '/api/vth/checklists/{id}', 'verb' => 'DELETE'],
        // A checklist run on a case: submit one, read them all.
    ['name' => 'taskChecklist#submit', 'url' => '/api/cases/{id}/checklist-results', 'verb' => 'POST'],
    ['name' => 'taskChecklist#runs',   'url' => '/api/cases/{id}/checklist-results', 'verb' => 'GET'],
    // An external inspector's run is a portal task (inspection-checklists-onto-task 4.3).
    ['name' => 'externalInspectionRun#assign', 'url' => '/api/cases/{id}/checklist-runs/external', 'verb' => 'POST'],
        // deprecated alias: /api/cases/{id}/checklist-results, remove after the
        // next major. The offline field-inspection leaf replays to the old URL.
    ['name' => 'taskChecklist#submitLegacyPath', 'url' => '/api/vth/cases/{id}/inspection-result',  'verb' => 'POST'],
    ['name' => 'taskChecklist#runsLegacyPath',   'url' => '/api/vth/cases/{id}/inspection-results', 'verb' => 'GET'],
        // What an inspector captured at the site. The metadata validator and
        // the transcription queue both shipped with mobiel-inspectie-offline
        // and had no door, so a photo or a voice memo reached nobody and the
        // fieldEvidence page read a schema nothing wrote.
    ['name' => 'fieldEvidence#capture', 'url' => '/api/inspections/{inspectionRef}/evidence', 'verb' => 'POST'],
        // The sync frame's conflict card keeps the device's text or the office's.
    ['name' => 'conflictRecord#resolve', 'url' => '/api/conflict-records/{id}/resolve', 'verb' => 'POST'],
        // A supervision plan's figures, counted from its inspections, and a
        // proposed schedule that is shown before anything is planned
        // (supervision-plan-page).
    ['name' => 'supervisionPlan#plannedMap',       'url' => '/api/supervision-plans/planned-map',           'verb' => 'GET'],
    ['name' => 'supervisionPlan#progressForYear',  'url' => '/api/supervision-plans/year/{year}/progress',   'verb' => 'GET'],
    ['name' => 'supervisionPlan#scheduleProposalForYear', 'url' => '/api/supervision-plans/year/{year}/schedule-proposal', 'verb' => 'GET'],
    ['name' => 'supervisionPlan#progress',         'url' => '/api/supervision-plans/{id}/progress',          'verb' => 'GET'],
    ['name' => 'supervisionPlan#scheduleProposal', 'url' => '/api/supervision-plans/{id}/schedule-proposal', 'verb' => 'GET'],
        // Per-case advice requests, on any case type.
    ['name' => 'advice#createForCase', 'url' => '/api/cases/{id}/advice-requests', 'verb' => 'POST'],
    ['name' => 'advice#getForCase',    'url' => '/api/cases/{id}/advice-requests', 'verb' => 'GET'],
        // DEPRECATED ALIASES of the two above, for one release. Each has its
        // own method name because Routes::standard() rejects duplicate names.
    ['name' => 'advice#createForCaseLegacyPath', 'url' => '/api/vth/cases/{id}/advice-requests', 'verb' => 'POST'],
    ['name' => 'advice#getForCaseLegacyPath',    'url' => '/api/vth/cases/{id}/advice-requests', 'verb' => 'GET'],

        // ── Berichtenbox (government inbox integration) ─────────────────
    ['name' => 'berichtenbox#send',     'url' => '/api/berichtenbox/send',                 'verb' => 'POST'],
    ['name' => 'berichtenbox#messages', 'url' => '/api/berichtenbox/messages',             'verb' => 'GET'],

        // ── Beschikking (compose -> onderteken -> Berichtenbox -> archief) ──
        // Specific verb/suffix routes precede the generic PATCH /{id} wildcard.
    ['name' => 'beschikking#create',      'url' => '/api/beschikkingen',                       'verb' => 'POST'],
    ['name' => 'beschikking#show',        'url' => '/api/beschikkingen/{id}',                  'verb' => 'GET'],
    ['name' => 'beschikking#auditPakket', 'url' => '/api/beschikkingen/{id}/audit-pakket',     'verb' => 'GET'],
    ['name' => 'beschikking#akkoord',     'url' => '/api/beschikkingen/{id}/akkoord',          'verb' => 'PATCH'],
    ['name' => 'beschikking#onderteken',  'url' => '/api/beschikkingen/{id}/onderteken',       'verb' => 'PATCH'],
    ['name' => 'beschikking#verzend',     'url' => '/api/beschikkingen/{id}/verzend',          'verb' => 'PATCH'],
    ['name' => 'beschikking#successor', 'url' => '/api/beschikkingen/{id}/successor', 'verb' => 'POST'],
    ['name' => 'caseDecisionLetterChain#index', 'url' => '/api/cases/{id}/decision-letters', 'verb' => 'GET'],
    ['name' => 'beschikking#update',      'url' => '/api/beschikkingen/{id}',                  'verb' => 'PATCH'],

        // ── Consultation (advice requests and responses) ─────────────────
    ['name' => 'consultation#index',               'url' => '/api/consultations/case/{caseId}',                'verb' => 'GET'],
    ['name' => 'consultation#create',              'url' => '/api/consultations',                              'verb' => 'POST'],
    // Before {id}, so the router does not read these words as an id.
    ['name' => 'consultationReport#dueSoon',             'url' => '/api/consultations/due-soon',                     'verb' => 'GET'],
    ['name' => 'consultationReport#bottlenecks',         'url' => '/api/consultations/bottlenecks',                  'verb' => 'GET'],
    ['name' => 'consultationReport#board',               'url' => '/api/consultations/board',                        'verb' => 'GET'],
    ['name' => 'consultationReport#inbox',               'url' => '/api/consultations/inbox',                        'verb' => 'GET'],
    ['name' => 'consultation#overdue',             'url' => '/api/consultations/overdue',                      'verb' => 'GET'],
    ['name' => 'consultation#show',                'url' => '/api/consultations/{id}',                         'verb' => 'GET'],
    ['name' => 'consultation#delete',              'url' => '/api/consultations/{id}',                         'verb' => 'DELETE'],
    ['name' => 'consultation#updateStatus',        'url' => '/api/consultations/{id}/status',                  'verb' => 'POST'],
    ['name' => 'consultation#submitResponse',      'url' => '/api/consultations/{id}/response',                'verb' => 'POST'],
    ['name' => 'consultation#acknowledgeNegativeAdvice', 'url' => '/api/consultations/{id}/acknowledge-negative-advice', 'verb' => 'POST'],
    ['name' => 'consultation#negativeAdviceOnCase', 'url' => '/api/cases/{caseId}/negative-advice', 'verb' => 'GET'],
    ['name' => 'consultation#acknowledgeNegativeAdviceOnCase', 'url' => '/api/cases/{caseId}/negative-advice/acknowledge', 'verb' => 'POST'],
    ['name' => 'consultation#requestExtension',    'url' => '/api/consultations/{id}/extension',               'verb' => 'POST'],
    ['name' => 'consultation#approveExtension',    'url' => '/api/consultations/{id}/extension/approve',       'verb' => 'POST'],
    ['name' => 'consultationLink#externalLink',     'url' => '/api/consultations/{id}/external-link',           'verb' => 'POST'],
    ['name' => 'consultationLink#collectAdvice',   'url' => '/api/consultations/{id}/advice',                  'verb' => 'POST'],
    ['name' => 'advisoryBody#listAdvisoryBodies',   'url' => '/api/advisory-bodies',                            'verb' => 'GET'],
    ['name' => 'advisoryBody#searchAdvisoryBodies', 'url' => '/api/advisory-bodies/search',                     'verb' => 'GET'],
        // The token-addressed external consultation surface is GONE. Nothing
        // ever minted the `secureToken` these two read, so neither could be
        // entered; AdvisoryBodyService records why its minter was deleted.
        // An advisory body now answers through an OpenRegister access link
        // declaring `comment` (#3817), minted by consultation#externalLink.

        // ── Email (outbound case communication) ─────────────────────────
    ['name' => 'email#send',             'url' => '/api/email/{caseId}/send',            'verb' => 'POST'],
    ['name' => 'email#sendFromTemplate', 'url' => '/api/email/{caseId}/send-template',   'verb' => 'POST'],
    ['name' => 'email#preview',          'url' => '/api/email/{caseId}/preview',         'verb' => 'POST'],
    ['name' => 'email#templates',        'url' => '/api/email/templates/{caseTypeId}',   'verb' => 'GET'],

        // Email template versioning + IMAP settings (leaf-first: NC Mail still owns send/list/link).
    ['name' => 'emailTemplate#listTemplates',  'url' => '/api/casetypes/{caseTypeId}/email-templates',                  'verb' => 'GET'],
    ['name' => 'emailTemplate#createTemplate', 'url' => '/api/casetypes/{caseTypeId}/email-templates',                  'verb' => 'POST'],
    ['name' => 'emailTemplate#variables',      'url' => '/api/casetypes/{caseTypeId}/email-templates/variables',         'verb' => 'GET'],
    ['name' => 'emailTemplate#updateTemplate', 'url' => '/api/email-templates/{templateId}',                            'verb' => 'PUT'],
    ['name' => 'emailTemplate#prefillDraft',   'url' => '/api/cases/{caseId}/email-templates/{templateId}/draft',       'verb' => 'POST'],
    // The account the background jobs (the termijn reminder sweep) write as. Admin only.
    ['name' => 'backgroundServiceAccount#show', 'url' => '/api/settings/background-service-account', 'verb' => 'GET'],
    ['name' => 'backgroundServiceAccount#save', 'url' => '/api/settings/background-service-account', 'verb' => 'PUT'],
    // Which groups may see each contributed dashboard widget. Admin only.
    ['name' => 'widgetAudience#show', 'url' => '/api/settings/widget-audience', 'verb' => 'GET'],
    ['name' => 'widgetAudience#save', 'url' => '/api/settings/widget-audience', 'verb' => 'PUT'],
    // The resident notice texts on the General tab ('Tekst per melding', instance-notice-texts). Admin only.
    ['name' => 'residentNoticeTexts#index',   'url' => '/api/settings/notice-texts',               'verb' => 'GET'],
    ['name' => 'residentNoticeTexts#save',    'url' => '/api/settings/notice-texts/{key}',         'verb' => 'PUT'],
    ['name' => 'residentNoticeTexts#restore', 'url' => '/api/settings/notice-texts/{key}/restore', 'verb' => 'POST'],
    ['name' => 'residentNoticeTexts#preview', 'url' => '/api/settings/notice-texts/{key}/preview', 'verb' => 'POST'],
    ['name' => 'emailSettings#getSettings',    'url' => '/api/settings/email',                                          'verb' => 'GET'],
    ['name' => 'emailSettings#saveSettings',   'url' => '/api/settings/email',                                          'verb' => 'PUT'],
    ['name' => 'emailSettings#mailAccounts',    'url' => '/api/settings/email/mail-accounts',                             'verb' => 'GET'],

    // Inbound-mail-filters: the intake log as a surface, and the two named acts
    // a handler can perform on a message that should not have come to us. Every
    // one of these is gated on the intake role in the controller body, because
    // the log holds the original of every message the mailbox received.
    ['name' => 'mailIntake#index',   'url' => '/api/mail-intake/log',                    'verb' => 'GET'],
    ['name' => 'mailIntake#show',    'url' => '/api/mail-intake/log/{entryId}',          'verb' => 'GET'],
    ['name' => 'mailIntake#release', 'url' => '/api/mail-intake/log/{entryId}/release',  'verb' => 'POST'],
    ['name' => 'mailIntake#junk',    'url' => '/api/mail-intake/log/{entryId}/junk',     'verb' => 'POST'],
    ['name' => 'mailIntake#bounce',  'url' => '/api/mail-intake/log/{entryId}/bounce',   'verb' => 'POST'],
    ['name' => 'mailIntake#move',    'url' => '/api/mail-intake/log/{entryId}/move',     'verb' => 'POST'],
        // inbound-messages-consume-integriq: the fifth act on a log entry.
        // The other four release, junk, bounce and move a message; none of
        // them let a handler who KNOWS which case a message belongs on say so,
        // and `release` files it on the case the matcher already chose. Behind
        // the same intake role, plus a per-case read guard on the case the
        // handler picked.
    ['name' => 'mailIntake#fileOnCase', 'url' => '/api/mail-intake/log/{entryId}/file-on-case', 'verb' => 'POST'],

    // Intake-triage-and-refusal: what a case type asks for before a case of it
    // exists, and the three acts an intake worker performs. `requirements` is
    // the declaration the create form draws itself from and needs only a
    // session; `refuse` goes through CaseAccessGuard because it mutates a case;
    // `queue`, `sleep` and `fanOut` are gated on the intake role in the
    // controller body, because they read and write the triage queue.
    ['name' => 'intakeTriage#requirements', 'url' => '/api/intake/case-types/{caseTypeId}/requirements', 'verb' => 'GET'],
    ['name' => 'intakeTriage#refuse',       'url' => '/api/cases/{caseId}/refuse',                       'verb' => 'POST'],
    // Decision outcomes on the case: intake ends with an ontvankelijkheid
    // verdict on the case types that declare one. It goes through the same
    // per-case guard `refuse` does, because it mutates a case and, on an
    // inadmissible verdict, closes it.
    ['name' => 'intakeTriage#judgeAdmissibility', 'url' => '/api/cases/{caseId}/admissibility',          'verb' => 'POST'],
    // The completeness items the case type declares, ticked against the case (case read access).
    ['name' => 'caseCompleteness#show',     'url' => '/api/cases/{caseId}/completeness',                 'verb' => 'GET'],
    ['name' => 'intakeTriage#queue',        'url' => '/api/intake/triage',                               'verb' => 'GET'],
    ['name' => 'intakeTriage#sleepItem',    'url' => '/api/intake/triage/{entryId}/sleep',                'verb' => 'POST'],
    ['name' => 'intakeTriage#fanOut',       'url' => '/api/intake/fan-out',                              'verb' => 'POST'],
    // Email-to-case matching (email-case-matching): each user's own settings, and the instance's.
    ['name' => 'caseEmailMatch#getSettings',   'url' => '/api/settings/email-case-matching',                             'verb' => 'GET'],
    ['name' => 'caseEmailMatch#saveSettings',  'url' => '/api/settings/email-case-matching',                             'verb' => 'PUT'],
    ['name' => 'caseEmailMatch#getInstanceSettings',  'url' => '/api/settings/email-case-matching/instance',     'verb' => 'GET'],
    ['name' => 'caseEmailMatch#saveInstanceSettings', 'url' => '/api/settings/email-case-matching/instance',     'verb' => 'PUT'],

        // ── Template (workflow step templates) ──────────────────────────
    ['name' => 'template#index',    'url' => '/api/templates',           'verb' => 'GET'],
    ['name' => 'template#show',     'url' => '/api/templates/{id}',      'verb' => 'GET'],
    ['name' => 'template#activate', 'url' => '/api/templates/{id}/activate', 'verb' => 'POST'],

        // ── WOO (Wet open overheid) operations ──────────────────────────
    // Which documents of a case still wait for an assessment, with titles (document-assessment REQ-DAS-001). Generic: any case type.
    ['name' => 'documentAssessment#outstanding', 'url' => '/api/cases/{id}/document-assessments/outstanding', 'verb' => 'GET'],
    ['name' => 'documentAssessment#index', 'url' => '/api/cases/{id}/document-assessments', 'verb' => 'GET'],
    ['name' => 'assessedCase#bulkAssess',      'url' => '/api/cases/{id}/woo/assessment',     'verb' => 'POST'],
    ['name' => 'assessedCase#extendDeadline',  'url' => '/api/cases/{id}/woo/extend-deadline','verb' => 'POST'],
    ['name' => 'assessedCase#createDecision',  'url' => '/api/cases/{id}/woo/decision',       'verb' => 'POST'],
    // The letter a case type declares for a purpose (documentDrafts.<purpose>): the decision dialog's letter row.
    ['name' => 'caseLetter#show',  'url' => '/api/cases/{id}/letters/{purpose}', 'verb' => 'GET'],
    ['name' => 'caseLetter#draft', 'url' => '/api/cases/{id}/letters/{purpose}', 'verb' => 'POST'],
    ['name' => 'assessedCase#publishDecision', 'url' => '/api/cases/{id}/woo/publish',        'verb' => 'POST'],
    ['name' => 'assessedCase#withdrawPublication', 'url' => '/api/cases/{id}/woo/withdraw',   'verb' => 'POST'],
    // Lodge a remedy (bezwaar, ...) against a decided case; the case type's remedy declaration names the case type it opens (woo-case-screens-and-objections REQ-RML-001, generic per decision 182).
    ['name' => 'remedy#lodge', 'url' => '/api/cases/{id}/remedy', 'verb' => 'POST'],
    // Woo review reports (woo-review-reports): opt-in per organisation, the reader check is in the body.
    ['name' => 'wooReport#throughput', 'url' => '/api/document-review/reports/throughput', 'verb' => 'GET'],
        // deprecated alias: /api/document-review/reports/throughput, remove after the next major.
    ['name' => 'wooReport#throughputLegacyPath', 'url' => '/api/woo/reports/throughput', 'verb' => 'GET'],
    ['name' => 'wooReport#offered', 'url' => '/api/reports/offered', 'verb' => 'GET'],
    ['name' => 'mailPartiesReport#show', 'url' => '/api/cases/{id}/reports/mail-parties', 'verb' => 'GET'],
    // Woo review (woo-review-triage): relevance apart from the verdict, and the case summary.
    ['name' => 'documentReview#summary',   'url' => '/api/cases/{id}/review/summary', 'verb' => 'GET'],
    ['name' => 'documentVerdicts#forCase', 'url' => '/api/cases/{id}/review/verdicts', 'verb' => 'GET'],
    // A reply to the resident kept as the caller's draft on the case (DqCaseContact "Opslaan als concept").
    ['name' => 'caseReplyDraft#show', 'url' => '/api/cases/{id}/reply-draft', 'verb' => 'GET'],
    ['name' => 'caseReplyDraft#save', 'url' => '/api/cases/{id}/reply-draft', 'verb' => 'PUT'],
    // The Contact tab's thread: contact moments and portal messages with the resident (REQ-PORTAL-RT-01).
    ['name' => 'caseResidentThread#thread', 'url' => '/api/cases/{id}/resident-thread', 'verb' => 'GET'],
    ['name' => 'documentReview#relevance', 'url' => '/api/cases/{id}/review/documents/{documentRef}/relevance', 'verb' => 'POST'],
    ['name' => 'documentReview#batches',     'url' => '/api/cases/{id}/review/batches', 'verb' => 'GET'],
    ['name' => 'documentReview#createBatch', 'url' => '/api/cases/{id}/review/batches', 'verb' => 'POST'],
    ['name' => 'documentReview#pagesSeen',   'url' => '/api/cases/{id}/review/documents/{documentRef}/pages-seen', 'verb' => 'POST'],
    // Triage rules (woo-review-triage REQ-WRT-002): visible rules that mark unmarked documents without opening them.
    ['name' => 'triageRule#index',   'url' => '/api/cases/{id}/review/triage/rules', 'verb' => 'GET'],
    ['name' => 'triageRule#create',  'url' => '/api/cases/{id}/review/triage/rules', 'verb' => 'POST'],
    ['name' => 'triageRule#update',  'url' => '/api/cases/{id}/review/triage/rules/{ruleId}', 'verb' => 'PUT'],
    ['name' => 'triageRule#destroy', 'url' => '/api/cases/{id}/review/triage/rules/{ruleId}', 'verb' => 'DELETE'],
    ['name' => 'triageRule#apply',   'url' => '/api/cases/{id}/review/triage/apply', 'verb' => 'POST'],
    // Document review recall (woo-review-recall-and-stopping, generic per decision 182): the stopping rule and recall samples.
    ['name' => 'recall#recall',              'url' => '/api/cases/{id}/review/recall', 'verb' => 'GET'],
    ['name' => 'recall#declareStoppingRule', 'url' => '/api/cases/{id}/review/stopping-rule', 'verb' => 'POST'],
    ['name' => 'recall#drawSample',          'url' => '/api/cases/{id}/review/recall/samples', 'verb' => 'POST'],
    ['name' => 'recall#judge',               'url' => '/api/cases/{id}/review/recall/samples/{sampleId}/judgements', 'verb' => 'POST'],
    // A resident starts a Woo request from their portal dossier (woo-request-from-a-portal-dossier):
    // portaliq forwards the endpoint action `startWooVerzoek` here with a signed X-Portal-Subject assertion.
    ['name' => 'portalRequest#start', 'url' => '/api/portal/woo-verzoek', 'verb' => 'POST'],
    // Re-verify what a Woo delivery sent out (woo-delivered-set-is-a-record REQ-WDS-003).
    ['name' => 'wooDeliveredSet#verify', 'url' => '/api/cases/{id}/woo/delivered-sets/{setId}/verify', 'verb' => 'GET'],
    ['name' => 'wooDeliveredSet#item', 'url' => '/api/cases/{id}/woo/delivered-sets/{setId}/items/{index}', 'verb' => 'GET', 'requirements' => ['index' => '\d+']],
    ['name' => 'wooDeliveredSet#file', 'url' => '/api/cases/{id}/woo/delivered-sets/{setId}/items/{index}/{side}', 'verb' => 'GET', 'requirements' => ['index' => '\d+', 'side' => 'original|delivered']],
    ['name' => 'portalPermit#changePlate', 'url' => '/api/portal/vergunning/kenteken', 'verb' => 'POST'],
    // The person a form named, such as a second signer, signs or refuses from the portal
    // (obligations-placed-at-intake); portaliq forwards with a signed X-Portal-Subject assertion.
    ['name' => 'portalObligation#settle', 'url' => '/api/portal/obligations/settle', 'verb' => 'POST'],
    ['name' => 'portalObligation#open', 'url' => '/api/portal/obligations/open', 'verb' => 'POST'],
    // A resident pays the fee of the case they filed (portal-fee-pay-action REQ-PFP-001);
    // portaliq forwards the endpoint action `payFee` with a signed X-Portal-Subject assertion.
    ['name' => 'portalFee#pay', 'url' => '/api/portal/fee/pay', 'verb' => 'POST'],
    ['name' => 'portalFee#status', 'url' => '/api/portal/fee/status', 'verb' => 'POST'],
    // Gather documents on a Woo case (woo-requests-gather-documents-from-sources D-2, D-3).
    ['name' => 'wooSources#index',  'url' => '/api/cases/{id}/woo/sources',        'verb' => 'GET'],
    ['name' => 'wooSources#search', 'url' => '/api/cases/{id}/woo/sources/search', 'verb' => 'POST'],
    ['name' => 'wooSources#add',    'url' => '/api/cases/{id}/woo/sources/add',    'verb' => 'POST'],
    // The corpus of a Woo request (woo-request-corpus-collection).
    ['name' => 'wooCollection#plan',       'url' => '/api/cases/{id}/woo/plan',                                    'verb' => 'GET'],
    ['name' => 'wooCollection#recordPlan', 'url' => '/api/cases/{id}/woo/plan',                                    'verb' => 'PUT'],
    ['name' => 'wooCollection#report',     'url' => '/api/cases/{id}/woo/collection',                              'verb' => 'GET'],
    ['name' => 'wooCollection#exclude',    'url' => '/api/cases/{id}/woo/documents/{documentRef}/exclude',         'verb' => 'POST'],
    ['name' => 'wooCollection#queries',    'url' => '/api/cases/{id}/woo/collection/queries',                      'verb' => 'GET'],
    ['name' => 'wooCollection#storeQuery', 'url' => '/api/cases/{id}/woo/collection/queries',                      'verb' => 'POST'],
    ['name' => 'wooCollection#rerun',      'url' => '/api/cases/{id}/woo/collection/queries/{queryId}/rerun',      'verb' => 'POST'],
    // Case-scoped reviewer access (case-reviewer-access REQ-CRA-004): administrator only, once after an upgrade.
    ['name' => 'caseReviewerAccess#reconcile', 'url' => '/api/cases/reviewer-access/reconcile', 'verb' => 'POST'],
    // The requester answers the organisation's question from Mijn zaken (woo-dossier-shared-with-the-requester):
    // portaliq forwards the row action `beantwoordVraag` here with a signed X-Portal-Subject assertion.
    ['name' => 'portalWooAnswer#answer', 'url' => '/api/portal/vragen/antwoord', 'verb' => 'POST'],
    // The external inspector completes their inspection task (inspection-checklists-onto-task 4.3):
    // portaliq forwards the task's completeVia action here with a signed X-Portal-Subject assertion.
    ['name' => 'portalInspection#complete', 'url' => '/api/portal/inspectie/checklist', 'verb' => 'POST'],
    // An advisory body's portal account answers its advice task (advice-onto-task 4.5b):
    // portaliq forwards the task's completeVia action here with a signed X-Portal-Subject assertion.
    ['name' => 'portalAdvice#complete', 'url' => '/api/portal/advies/antwoord', 'verb' => 'POST'],

        // LLM-assisted redaction-span proposal (woo-llm-anonymisation): an ASSIST
        // to the existing WOORedactionService, never a replacement — proposals are
        // always human-reviewed (proposeRedaction → reviewRedactionProposal) before
        // any hand-off to the unchanged Docudesk/manual redaction pipeline.
    [
        'name'         => 'assessedCase#proposeRedaction',
        'url'          => '/api/cases/{id}/woo/documents/{documentRef}/redaction-proposal',
        'verb'         => 'POST',
        'requirements' => ['documentRef' => '[^/]+'],
    ],
    [
        'name'         => 'assessedCase#reviewRedactionProposal',
        'url'          => '/api/cases/{id}/woo/documents/{documentRef}/redaction-proposal/review',
        'verb'         => 'POST',
        'requirements' => ['documentRef' => '[^/]+'],
    ],

        // The redaction step: a partly public document gets its redacted copy through filinq, or by upload
        // (partly-public-documents-get-a-redacted-copy).
    ['name' => 'documentRedaction#index',  'url' => '/api/cases/{id}/redactions',                       'verb' => 'GET'],
    ['name' => 'documentRedaction#detect', 'url' => '/api/cases/{id}/redactions/{documentRef}/detect', 'verb' => 'POST', 'requirements' => ['documentRef' => '[^/]+']],
    ['name' => 'documentRedaction#check',  'url' => '/api/cases/{id}/redactions/{documentRef}/check',  'verb' => 'POST', 'requirements' => ['documentRef' => '[^/]+']],
    ['name' => 'documentRedaction#redact', 'url' => '/api/cases/{id}/redactions/{documentRef}/redact', 'verb' => 'POST', 'requirements' => ['documentRef' => '[^/]+']],
    ['name' => 'documentRedaction#upload', 'url' => '/api/cases/{id}/redactions/{documentRef}/upload', 'verb' => 'POST', 'requirements' => ['documentRef' => '[^/]+']],

        // ── Milestone tracking ───────────────────────────────────────────
        // The milestone figures over the reader's open cases, for the Dashboard's Milestone progress widget (dossiq#5291).
    ['name' => 'milestoneBoard#index', 'url' => '/api/milestones/board', 'verb' => 'GET'],
    ['name' => 'milestone#progress', 'url' => '/api/cases/{caseId}/milestones/progress/{caseTypeId}', 'verb' => 'GET'],
    ['name' => 'milestone#caseProgress', 'url' => '/api/cases/{caseId}/milestones/progress', 'verb' => 'GET'],
    ['name' => 'milestone#mark',     'url' => '/api/cases/{caseId}/milestones/{milestoneId}/mark',    'verb' => 'POST'],
    ['name' => 'milestone#reverse',  'url' => '/api/cases/{caseId}/milestones/{milestoneId}/reverse', 'verb' => 'POST'],

    // What happens next on a case, and the gesture that moves it on
    // (task-dependencies-and-the-next-planned-action, gap register row 3.28).
    // READING the list of planned actions is not here: they are ordinary
    // OpenRegister objects and the case page reads them as it reads every
    // other collection, so a route for that would be the pass-through ADR-022
    // refuses. `next` answers the ONE action a handler is asked about, and
    // `complete` is the two writes that must not be three client calls.
    ['name' => 'plannedAction#next',     'url' => '/api/cases/{caseId}/planned-actions/next', 'verb' => 'GET'],
    ['name' => 'plannedAction#complete', 'url' => '/api/cases/{caseId}/planned-actions/{actionId}/complete', 'verb' => 'POST'],

        // ── Besluitvorming workflow ──────────────────────────────────────
        // The template activate route went with the besluitvorming bundles: they
        // are the `besluitvorming` package now, installed on request through the
        // package routes below (hydra ADR-118, decision 190).
    ['name' => 'package#index',   'url' => '/api/packages',              'verb' => 'GET'],
    ['name' => 'package#reload',  'url' => '/api/packages/reload',       'verb' => 'POST'],
    ['name' => 'package#install', 'url' => '/api/packages/{id}/install', 'verb' => 'POST'],
        // The two `agenda#` routes were removed with the agenda compiler: decidiq
        // owns agenda-building and meetings, and it surfaces them here through the
        // `decidesk-decisions` integration leaf. They served only the compiler view
        // and became unreachable the moment it went, which is the dead-endpoint
        // shape this programme already retired once on the AVG page.
    ['name' => 'publication#publish',             'url' => '/api/besluitvorming/cases/{id}/publish',        'verb' => 'POST'],

        // GIS map-layer CRUD removed (issue #112): base-layer config is now
        // declarative on OpenRegister's maps-overview surface (PDOK WMTS default,
        // overridable) — dossiq no longer manages WMS/WFS overlay layers.
        // ── DSO / Omgevingsloket (DSO controller endpoints) ──────────────
    ['name' => 'dso#dashboard',            'url' => '/api/dso/dashboard',                                'verb' => 'GET'],
    ['name' => 'dso#transitionStatus',     'url' => '/api/dso/cases/{caseId}/transition',                'verb' => 'POST'],
    ['name' => 'dso#generateBeschikking',  'url' => '/api/dso/cases/{caseId}/beschikking',               'verb' => 'POST'],
    ['name' => 'dso#initiateSamenwerking', 'url' => '/api/dso/cases/{caseId}/samenwerking',              'verb' => 'POST'],
    ['name' => 'dso#respondSamenwerking',  'url' => '/api/dso/samenwerking/{samenwerkId}/respond',       'verb' => 'POST'],
    ['name' => 'dsoRequest#show',          'url' => '/api/dso/cases/{caseId}/request',                   'verb' => 'GET'],
    ['name' => 'dso#doorsturen',           'url' => '/api/dso/cases/{caseId}/doorsturen',                'verb' => 'POST'],
    ['name' => 'dossierExport#export',     'url' => '/api/dossier/{caseId}/export',                      'verb' => 'GET'],

        // ── KCC-werkplek bridge (kcc-werkplek-zaaksysteem-bridge) ───────
    ['name' => 'contactMoment#create',            'url' => '/api/contactmomenten',                     'verb' => 'POST'],
    ['name' => 'contactMoment#index',             'url' => '/api/contactmomenten',                     'verb' => 'GET'],
    ['name' => 'contactMoment#voorblad',          'url' => '/api/kcc/voorblad',                        'verb' => 'GET'],
    ['name' => 'contactMoment#statusGeven',       'url' => '/api/kcc/quick-actions/status-geven',      'verb' => 'POST'],
    ['name' => 'contactMoment#nieuweZaak',        'url' => '/api/kcc/quick-actions/nieuwe-zaak',       'verb' => 'POST'],
    ['name' => 'contactMoment#klachtRegistreren', 'url' => '/api/kcc/quick-actions/klacht-registreren', 'verb' => 'POST'],
    ['name' => 'contactMoment#doorverbinden',     'url' => '/api/kcc/quick-actions/doorverbinden',     'verb' => 'POST'],
    ['name' => 'contactMoment#acceptDoorverbinding', 'url' => '/api/kcc/doorverbindingen/{id}/accept', 'verb' => 'POST'],
    ['name' => 'contactMoment#rejectDoorverbinding', 'url' => '/api/kcc/doorverbindingen/{id}/reject', 'verb' => 'POST'],
    ['name' => 'belplan#route',                   'url' => '/api/kcc/belplannen/route',                'verb' => 'POST'],
    ['name' => 'belplan#index',                   'url' => '/api/kcc/belplannen',                      'verb' => 'GET'],
    ['name' => 'belplan#create',                  'url' => '/api/kcc/belplannen',                      'verb' => 'POST'],
    ['name' => 'belplan#update',                  'url' => '/api/kcc/belplannen/{id}',                 'verb' => 'PUT'],
    ['name' => 'specialistBeschikbaarheid#index', 'url' => '/api/kcc/specialist-beschikbaarheid',      'verb' => 'GET'],

        // ── Complaints: the recurring-pattern figures of the process analysis page.
        // A complaint itself is a case of the klacht-behandeling case type
        // (complaints-are-a-case-type); the /api/complaints CRUD, hearing,
        // disposition and category routes retired with ComplaintService.
    ['name' => 'complaintPatterns#index',               'url' => '/api/complaints/patterns',           'verb' => 'GET'],
        // The reader's open complaints for the dashboard's My complaints tile (dossiq#5292).
    ['name' => 'myComplaints#index',                    'url' => '/api/complaints/mine',               'verb' => 'GET'],
        // The retention report behind the Archiving card on the reports page (dossiq#5279).
    ['name' => 'retentionReport#index',                 'url' => '/api/reports/retention',             'verb' => 'GET'],

        // ── Bezwaar hoorzitting (Awb art. 7:2): a session of the case type, planned,
        // waived and attended through /api/cases/{caseId}/sessions (case-session-with-parties-and-minutes 2.3).

    // The advisory committee's move of an advice request (Awb 7:13). The only
    // writer DeliberationStartGuard lets into advice-issued or inadmissible.
    ['name' => 'bezwaarAdviceRequest#transition', 'url' => '/api/bezwaar/advice-requests/{id}/transition', 'verb' => 'POST'],

    // The decision on an objection, Awb 7:11. `DecisionService` has held the
    // whole disposition matrix since the bezwaar lifecycle shipped and no
    // route reached any of it, so a jurist could hold the hearing and had
    // nowhere to write what it decided.
    ['name' => 'bezwaarDecision#draft',   'url' => '/api/bezwaar/{objectionId}/decision',          'verb' => 'POST'],
    ['name' => 'bezwaarDecision#publish', 'url' => '/api/bezwaar/decisions/{decisionId}/publish',  'verb' => 'POST'],


        // Archief / e-Depot handover is owned by OpenRegister (migrate-archival-to-or,
        // ADR-022): retention, transfer, proof and destruction run through OR's
        // /api/archival, /api/transfers, /api/settings/edepot surfaces. Dossiq
        // contributes retention config declaratively (x-openregister-archival on the
        // case schema) and places legal holds via CaseLegalHoldListener; it exposes
        // no archief endpoints of its own.
        // ── Mandaat-matrix authorization engine ────────────────────────────
    ['name' => 'mandaatMatrix#probe',           'url' => '/api/mandate/authorize',                    'verb' => 'POST'],
    ['name' => 'mandaatMatrix#importPreview',   'url' => '/api/mandate/import',                       'verb' => 'POST'],
    ['name' => 'mandaatMatrix#importApprove',   'url' => '/api/mandate/import/{importId}/approve',    'verb' => 'POST'],
    ['name' => 'mandaatMatrix#escalateCreate',  'url' => '/api/mandate/escalations',                  'verb' => 'POST'],
    ['name' => 'mandaatMatrix#escalateApprove', 'url' => '/api/mandate/escalations/{id}/approve',     'verb' => 'POST'],
    ['name' => 'mandaatMatrix#escalateReject',  'url' => '/api/mandate/escalations/{id}/reject',      'verb' => 'POST'],
    ['name' => 'mandaatMatrix#auditTrail',      'url' => '/api/mandate/cases/{caseId}/audit-trail',   'verb' => 'GET'],
    ['name' => 'mandaatMatrix#applicable',      'url' => '/api/mandate/cases/{caseId}/applicable',    'verb' => 'GET'],

        // Mandate-matrix ADMIN registries (procest#794). The settings panel has
        // always called these four collections; nothing declared them, so every
        // request was answered by Nextcloud's own HTML page under HTTP 200 and
        // four admin tabs rendered silently empty. Every target method carries
        // #[AuthorizedAdminSetting] — repointing the frontend at OpenRegister's
        // generic object route also resolves and also removes the symptom, and
        // would bypass that guard (the retracted first fix for procest#784).
    ['name' => 'mandaatRegistry#besluiten',          'url' => '/api/mandate/besluiten',           'verb' => 'GET'],
    ['name' => 'mandaatRegistry#mandatenCreate',     'url' => '/api/mandate/mandaten',            'verb' => 'POST'],
    ['name' => 'mandaatRegistry#mandatenUpdate',     'url' => '/api/mandate/mandaten/{id}',       'verb' => 'PATCH'],
    ['name' => 'organisatieRol#rollenIndex',         'url' => '/api/mandate/rollen',              'verb' => 'GET'],
    ['name' => 'organisatieRol#rollenCreate',        'url' => '/api/mandate/rollen',              'verb' => 'POST'],
    ['name' => 'organisatieRol#rollenUpdate',        'url' => '/api/mandate/rollen/{id}',         'verb' => 'PATCH'],
    ['name' => 'organisatieRol#rollenDestroy',       'url' => '/api/mandate/rollen/{id}',         'verb' => 'DELETE'],
    ['name' => 'organisatieRol#toewijzingenIndex',   'url' => '/api/mandate/toewijzingen',        'verb' => 'GET'],
    ['name' => 'organisatieRol#toewijzingenCreate',  'url' => '/api/mandate/toewijzingen',        'verb' => 'POST'],
    ['name' => 'organisatieRol#toewijzingenUpdate',  'url' => '/api/mandate/toewijzingen/{id}',   'verb' => 'PATCH'],

        // ── Handler vervanging/waarneming + bulk reassignment (handler-vervanging-waarneming) ──
    ['name' => 'substitution#index',           'url' => '/api/substitutions',                 'verb' => 'GET'],
    ['name' => 'substitution#create',          'url' => '/api/substitutions',                 'verb' => 'POST'],
    ['name' => 'substitution#substitutedWork', 'url' => '/api/substitutions/work',            'verb' => 'GET'],
        // Releasing a departed or absent handler's caseload builds a selection
        // and hands it to the SAME bulk job the Cases page uses, with the same
        // written justification. It grows no loop of its own (D-6).
    ['name' => 'substitution#releaseCaseload', 'url' => '/api/substitutions/release-caseload', 'verb' => 'POST'],
    ['name' => 'substitution#actions',         'url' => '/api/substitutions/{id}/actions',    'verb' => 'GET'],
    ['name' => 'substitution#revoke',          'url' => '/api/substitutions/{id}/revoke',     'verb' => 'POST'],
    ['name' => 'caseReassignment#reassignPreview', 'url' => '/api/reassignments/preview',      'verb' => 'POST'],

        // ── Handing a case to another team, and handing over a leaver's work ──
        // (handing-a-case-over). The internal handover addresses a CASE; the
        // federated zaakoverdracht stays on /api/transfers in caseSharing.
    ['name' => 'caseHandover#hand',        'url' => '/api/case/{caseId}/handover',                        'verb' => 'POST'],
    ['name' => 'caseHandover#accept',      'url' => '/api/case/{caseId}/handover/{transferId}/accept',    'verb' => 'POST'],
    ['name' => 'caseHandover#refuse',      'url' => '/api/case/{caseId}/handover/{transferId}/refuse',    'verb' => 'POST'],
    ['name' => 'caseHandover#outstanding', 'url' => '/api/teams/{team}/outstanding-handovers',            'verb' => 'GET'],

    // The chain of custody (read-only: the chain is written by the moves) and
    // the takeover request beside it (custody-and-handover-of-a-case).
    ['name' => 'caseCustody#chain',        'url' => '/api/case/{caseId}/custody',                         'verb' => 'GET'],
    ['name' => 'caseCustody#holder',       'url' => '/api/case/{caseId}/custody/holder',                  'verb' => 'GET'],
    ['name' => 'caseCustody#unit',         'url' => '/api/units/{unit}/custody',                          'verb' => 'GET'],
    ['name' => 'caseTakeover#ask',         'url' => '/api/case/{caseId}/takeover',                        'verb' => 'POST'],
    ['name' => 'caseTakeover#onCase',      'url' => '/api/case/{caseId}/takeovers',                       'verb' => 'GET'],
    ['name' => 'caseTakeover#accept',      'url' => '/api/case/{caseId}/takeover/{takeoverId}/accept',    'verb' => 'POST'],
    ['name' => 'caseTakeover#refuse',      'url' => '/api/case/{caseId}/takeover/{takeoverId}/refuse',    'verb' => 'POST'],

    // Dividing one case into two, and the dated reports inside one. The
    // DECIDING half of both shipped in #2945 as three pure classes with no
    // caller: CaseSplitPolicy, CaseSplitPlan and IncidentRecord answered
    // questions nobody was asking them. These are the doors that ask.
        // What the case type allows a split to divide, asked BEFORE the picker
        // draws so a handler reads the rule instead of discovering it from a
        // refusal after choosing (split-picker-asks-the-policy).
    ['name' => 'caseSplit#divisible',      'url' => '/api/case/{caseId}/split',                           'verb' => 'GET'],
    ['name' => 'caseSplit#split',          'url' => '/api/case/{caseId}/split',                           'verb' => 'POST'],
    ['name' => 'caseIncident#index',       'url' => '/api/case/{caseId}/incidents',                       'verb' => 'GET'],
    ['name' => 'caseIncident#record',      'url' => '/api/case/{caseId}/incidents',                       'verb' => 'POST'],
    ['name' => 'caseIncident#assign',      'url' => '/api/case/{caseId}/incidents/{incidentId}/assign',   'verb' => 'POST'],
    ['name' => 'caseIncident#settle',      'url' => '/api/case/{caseId}/incidents/{incidentId}/settle',   'verb' => 'POST'],
    ['name' => 'caseSeats#show',           'url' => '/api/case/{caseId}/seats',                           'verb' => 'GET'],
    ['name' => 'caseSeats#nameCoordinator', 'url' => '/api/case/{caseId}/seats/coordinator',              'verb' => 'PUT'],
    ['name' => 'leaverHandover#preview',   'url' => '/api/leaver-handover/preview',                       'verb' => 'POST'],
    ['name' => 'leaverHandover#execute',   'url' => '/api/leaver-handover/execute',                       'verb' => 'POST'],

        // ── Deadlines, accruing amounts and payouts (AWB 4:13/4:14/4:17) ─────────
        // Public webhook for payout callbacks: the finance app (X-Shillinq-Signature)
        // or the external payment provider (frozen X-Procest-Signature).
    ['name' => 'payoutCallback#callback', 'url' => '/api/payments/callback', 'verb' => 'POST'],
        // PERMANENT alias: the old URL is configured at external payment
        // providers, where no repair step can reach it. Never remove.
    ['name' => 'payoutCallback#callbackLegacyPath', 'url' => '/api/dossiq/openconnector/dwangsom-payment-callback', 'verb' => 'POST'],
        // Term instance lifecycle (caseworker / handler).
    ['name' => 'termijn#create',     'url' => '/api/deadlines/instances',                'verb' => 'POST'],
    ['name' => 'termijn#show',       'url' => '/api/deadlines/instances/{id}',           'verb' => 'GET'],
    ['name' => 'termijn#pauze',      'url' => '/api/deadlines/instances/{id}/pause',     'verb' => 'POST'],
    ['name' => 'termijn#hervat',     'url' => '/api/deadlines/instances/{id}/resume',    'verb' => 'POST'],
    ['name' => 'termijn#verleng',    'url' => '/api/deadlines/instances/{id}/extend',    'verb' => 'POST'],
    ['name' => 'termijn#voltooi',    'url' => '/api/deadlines/instances/{id}/complete',  'verb' => 'POST'],
        // deprecated alias: /api/deadlines/instances*, remove after the next major.
    ['name' => 'deadlineInstanceLegacyPath#create',  'url' => '/api/termijn/instances',             'verb' => 'POST'],
    ['name' => 'deadlineInstanceLegacyPath#show',    'url' => '/api/termijn/instances/{id}',        'verb' => 'GET'],
    ['name' => 'deadlineInstanceLegacyPath#pauze',   'url' => '/api/termijn/instances/{id}/pauze',  'verb' => 'POST'],
    ['name' => 'deadlineInstanceLegacyPath#hervat',  'url' => '/api/termijn/instances/{id}/hervat', 'verb' => 'POST'],
    ['name' => 'deadlineInstanceLegacyPath#verleng', 'url' => '/api/termijn/instances/{id}/verleng', 'verb' => 'POST'],
    ['name' => 'deadlineInstanceLegacyPath#voltooi', 'url' => '/api/termijn/instances/{id}/voltooi', 'verb' => 'POST'],
        // The four clocks on ONE CASE. Addressed by case and not by instance,
        // because a case page holds a case id and there are four instances
        // behind it: a statutory term, a planned end, an internal target and a
        // phase term. The `/citizen` read answers with the statutory term only.
    ['name' => 'caseTerms#index',    'url' => '/api/cases/{caseId}/terms',               'verb' => 'GET'],
    ['name' => 'caseTerms#citizen',  'url' => '/api/cases/{caseId}/terms/citizen',       'verb' => 'GET'],
        // Awb 4:5: asking the applicant and suspending the term are one act.
    ['name' => 'caseTerms#requestInformation', 'url' => '/api/cases/{caseId}/information-request',          'verb' => 'POST'],
    ['name' => 'caseTerms#receiveInformation', 'url' => '/api/cases/{caseId}/information-request/received', 'verb' => 'POST'],

        // Every aanvullingsverzoek ever sent on this case, and where each one
        // stands (aanvullingsverzoek-as-a-record, row 1.17). The two writes
        // above are unchanged URLs on purpose: asking is ONE act that sends
        // the letter, suspends the term and now writes the record, and a
        // second endpoint for the record would give the app two paths to a
        // statutory suspension.
    ['name' => 'caseTerms#aanvullingsverzoeken', 'url' => '/api/cases/{caseId}/aanvullingsverzoeken', 'verb' => 'GET'],
        // How old the work still standing is, read live over open cases only.
    ['name' => 'caseTerms#workloadAge', 'url' => '/api/deadlines/reports/open-workload-age', 'verb' => 'GET'],
        // deprecated alias: /api/deadlines/reports/open-workload-age, remove after the next major.
    ['name' => 'caseTerms#workloadAgeLegacyPath', 'url' => '/api/termijn/reports/open-workload-age', 'verb' => 'GET'],

        // AVG data subject requests, driven from the case
        // (data-subject-requests-drive-the-platform, REQ-AVG-DSR-01..03).
        // Consumes openregister `data-subject-rights-across-the-instance`:
        // the preview, the approved run and the subject's own export all
        // execute there. NOTHING HERE ERASES ANYTHING, which is why there is
        // no dossiq endpoint that takes an erase mode or a subject id: both
        // come off the case, so a caller cannot point this app's acts at a
        // person whose case they cannot reach.
    ['name' => 'dataSubjectRequest#preview',       'url' => '/api/cases/{caseId}/avg/erasure-preview', 'verb' => 'POST'],
    ['name' => 'dataSubjectRequest#run',           'url' => '/api/cases/{caseId}/avg/erasure-run',     'verb' => 'POST'],
    ['name' => 'dataSubjectRequest#requestExport', 'url' => '/api/cases/{caseId}/avg/subject-export',  'verb' => 'POST'],
    ['name' => 'dataSubjectRequest#exportState',   'url' => '/api/cases/{caseId}/avg/subject-export',  'verb' => 'GET'],
        // TermijnDefinitie ADMIN registry (REQ-TERM-ADMIN-001, procest#794).
        // DeadlineDefinitionsTab.vue has always called this collection; only
        // /api/termijn/instances* was declared, so the tab rendered empty.
    ['name' => 'termijnDefinitie#index',  'url' => '/api/deadlines/definitions',   'verb' => 'GET'],
    // What every term on this instance is counted against: the zone, and
    // whether an organisation calendar answers the Awt roll. The admin page
    // says which, because a roll that could not be made and a roll that was
    // not needed produce the same plausible date.
    ['name' => 'termijnDefinitie#calendar', 'url' => '/api/deadlines/calendar',    'verb' => 'GET'],
    ['name' => 'termijnDefinitie#create', 'url' => '/api/deadlines/definitions',      'verb' => 'POST'],
    ['name' => 'termijnDefinitie#update', 'url' => '/api/deadlines/definitions/{id}', 'verb' => 'PATCH'],
        // deprecated alias: /api/deadlines/definitions[/{id}] and /api/deadlines/calendar, remove after the next major.
    ['name' => 'termijnDefinitie#indexLegacyPath',    'url' => '/api/termijn/definities',      'verb' => 'GET'],
    ['name' => 'termijnDefinitie#calendarLegacyPath', 'url' => '/api/termijn/calendar',        'verb' => 'GET'],
    ['name' => 'termijnDefinitie#createLegacyPath',   'url' => '/api/termijn/definities',      'verb' => 'POST'],
    ['name' => 'termijnDefinitie#updateLegacyPath',   'url' => '/api/termijn/definities/{id}', 'verb' => 'PATCH'],
        // Notice of default, accruing amount, objection and payout
        // (case-money-is-configuration, REQ-DQM-003). Named for what they do.
    ['name' => 'accrualNotice#register',     'url' => '/api/notices-of-default',                       'verb' => 'POST'],
    ['name' => 'accrualNotice#show',         'url' => '/api/notices-of-default/{id}',                  'verb' => 'GET'],
    ['name' => 'caseNoticesOfDefault#index', 'url' => '/api/cases/{caseId}/notices-of-default',       'verb' => 'GET'],
    ['name' => 'accruingAmount#show',        'url' => '/api/accruing-amounts/{id}',                    'verb' => 'GET'],
    ['name' => 'accruingAmount#settle',      'url' => '/api/accruing-amounts/{id}/settle',             'verb' => 'POST'],
    ['name' => 'payout#prepare',             'url' => '/api/accruing-amounts/{id}/payout',             'verb' => 'POST'],
    ['name' => 'accruingAmount#objection',   'url' => '/api/accruing-amounts/{id}/objection',          'verb' => 'POST'],
    ['name' => 'accruingAmount#reconsider',  'url' => '/api/accruing-amounts/{id}/objection/reconsider', 'verb' => 'POST'],
        // Deprecated alias: the URLs above under /api/termijn/, remove one release after case-money-is-configuration.
    ['name' => 'accrualNotice#registerLegacyPath',    'url' => '/api/termijn/ingebrekestellingen',       'verb' => 'POST'],
    ['name' => 'accrualNotice#showLegacyPath',        'url' => '/api/termijn/ingebrekestellingen/{id}',  'verb' => 'GET'],
    ['name' => 'accruingAmount#showLegacyPath',       'url' => '/api/termijn/dwangsom/{id}',             'verb' => 'GET'],
    ['name' => 'accruingAmount#settleLegacyPath',     'url' => '/api/termijn/dwangsom/{id}/beschikking', 'verb' => 'POST'],
    ['name' => 'payout#prepareLegacyPath',            'url' => '/api/termijn/dwangsom/{id}/uitbetaling', 'verb' => 'POST'],
    ['name' => 'accruingAmount#objectionLegacyPath',  'url' => '/api/termijn/dwangsom/{id}/bezwaar',     'verb' => 'POST'],
    ['name' => 'accruingAmount#reconsiderLegacyPath', 'url' => '/api/termijn/dwangsom/{id}/bezwaar/heroverweging', 'verb' => 'POST'],
        // Reporting (manager / accountant).
    ['name' => 'deadlineReporting#dashboard',        'url' => '/api/deadlines/dashboard/kpi',          'verb' => 'GET'],
    ['name' => 'deadlineReporting#quarterlyReport',  'url' => '/api/deadlines/reports/quarterly',      'verb' => 'GET'],
    ['name' => 'deadlineReporting#annualStatement',  'url' => '/api/deadlines/reports/annual',         'verb' => 'GET'],
    ['name' => 'deadlineReporting#penaltyPayments',  'url' => '/api/deadlines/reports/penalty-payments', 'verb' => 'GET'],
    ['name' => 'deadlineNotices#notices',            'url' => '/api/deadlines/notices',                'verb' => 'GET'],
    ['name' => 'deadlineEndingFirst#index',          'url' => '/api/deadlines/ending-first',           'verb' => 'GET'],
        // The first response, counted and averaged from what was stored on the
        // cases at the time (term-configuration-beyond-the-case-type, row 8.24).
    ['name' => 'deadlineReporting#firstResponseReport', 'url' => '/api/deadlines/reports/first-response', 'verb' => 'GET'],
        // deprecated alias: /api/deadlines/dashboard/kpi and /api/deadlines/reports/*,
        // remove after the next major. External report consumers call these.
    ['name' => 'deadlineReporting#dashboardLegacyPath',           'url' => '/api/termijn/dashboard/kpi',            'verb' => 'GET'],
    ['name' => 'deadlineReporting#quarterlyReportLegacyPath',     'url' => '/api/termijn/reports/kwartaal',         'verb' => 'GET'],
    ['name' => 'deadlineReporting#annualStatementLegacyPath',     'url' => '/api/termijn/reports/jaarrekening',     'verb' => 'GET'],
    ['name' => 'deadlineReporting#firstResponseReportLegacyPath', 'url' => '/api/termijn/reports/eerste-reactie',   'verb' => 'GET'],

        // ── ZGW DRC Case Dossier (document-zaakdossier spec) ────────────
        // Specific endpoints precede the {infoObjectId} wildcards so bulk/status routes resolve first.
    ['name' => 'case_documents#listDossier',          'url' => '/api/cases/{caseId}/dossier',                     'verb' => 'GET'],
    ['name' => 'case_documents#uploadDocument',       'url' => '/api/cases/{caseId}/dossier',                     'verb' => 'POST'],
        // documents-live-on-the-case: the documents joined to this case whose file
        // lives in another case's folder, as the Files tab's linked rows.
    ['name' => 'linkedDocuments#index',            'url' => '/api/cases/{caseId}/dossier/linked',              'verb' => 'GET'],
    // scan-verdict-on-the-row: what files_antivirus recorded for one file, for
    // the Scan column and the document properties dialog. dossiq scans nothing.
    ['name' => 'scanVerdict#show',                 'url' => '/api/files/{fileId}/scan',                        'verb' => 'GET'],
        // inbound-messages-consume-integriq: reading a saved `.eml` or `.msg`
        // on a case as the message it is. dossiq parses nothing: the bytes go
        // to integriq's MessageParser and the parsed message is filed on the
        // case beside the original, which is never moved or deleted.
    ['name' => 'savedMail#read',                   'url' => '/api/cases/{caseId}/files/{fileId}/read-as-message', 'verb' => 'POST'],
    // A case file opened in the editor: the file is shared with the caller for editing after the case checks.
    ['name' => 'caseFileEditor#open',              'url' => '/api/cases/{caseId}/files/{fileId}/editor',      'verb' => 'POST'],
    // A new document from a document type's starting file: filed on the case under the type, then opened in the editor.
    ['name' => 'caseStartingDocument#index',      'url' => '/api/cases/{caseId}/starting-documents',          'verb' => 'GET'],
    ['name' => 'caseStartingDocument#create',     'url' => '/api/cases/{caseId}/starting-documents/{documentTypeId}', 'verb' => 'POST'],
    // A case file's earlier versions, read through the case as the file's owner (the reader's versions DAV holds none of them).
    ['name' => 'caseFileVersions#index',           'url' => '/api/cases/{caseId}/files/{fileId}/versions',    'verb' => 'GET'],
    ['name' => 'caseFileVersions#download',        'url' => '/api/cases/{caseId}/files/{fileId}/versions/{revision}', 'verb' => 'GET'],
    ['name' => 'caseFileVersions#restore',         'url' => '/api/cases/{caseId}/files/{fileId}/versions/{revision}/restore', 'verb' => 'POST'],
    // people-on-the-case: who can be asked for a file, and the asking.
    ['name' => 'fileRequest#parties',              'url' => '/api/cases/{caseId}/file-requests/parties',       'verb' => 'GET'],
    ['name' => 'fileRequest#create',               'url' => '/api/cases/{caseId}/file-requests',               'verb' => 'POST'],
    ['name' => 'case_documents_download#downloadZip',  'url' => '/api/cases/{caseId}/dossier/zip',                 'verb' => 'POST'],
    // The ticked documents merged into one PDF in the case folder, by filinq (DqManageDocuments "Samenvoegen tot pdf").
    ['name' => 'caseDocumentMerge#merge',          'url' => '/api/cases/{caseId}/dossier/merge',               'verb' => 'POST'],
        // Generate document: asks Filinq to render a library template over
        // the case (DocumentGenerationRequestedEvent) and files the result
        // as an informatieobject + join, the same filing a flow's
        // filinq.generate-document step gets.
    ['name' => 'caseDocumentGeneration#generateDocument', 'url' => '/api/cases/{caseId}/dossier/generate',        'verb' => 'POST'],
    ['name' => 'case_documents#linkExisting',         'url' => '/api/cases/{caseId}/dossier/{infoObjectId}/link', 'verb' => 'POST'],
    ['name' => 'case_documents#unlinkDocument',       'url' => '/api/cases/{caseId}/dossier/{infoObjectId}/link', 'verb' => 'DELETE'],
    // approval-chain-on-the-document REQ-BVL-005. Which documents are in a
    // route and at which step, asked for the whole Files tab in one call. It
    // is a READ of decidiq's route state and never a stored copy on the
    // document: a copy is written once and disagrees with the route the first
    // time somebody approves from decidiq's own page.
    ['name' => 'case_documents#approvalMarkers',      'url' => '/api/informatieobjecten/approval-markers',       'verb' => 'GET'],
    ['name' => 'case_documents#bulkTransitionStatus', 'url' => '/api/informatieobjecten/bulk/status',            'verb' => 'POST'],
    ['name' => 'case_documents#bulkUpdateMetadata',   'url' => '/api/informatieobjecten/bulk/metadata',          'verb' => 'POST'],
    ['name' => 'documentCopy#bulkCopy',           'url' => '/api/informatieobjecten/bulk/copy',              'verb' => 'POST'],
    ['name' => 'case_documents#transitionStatus',     'url' => '/api/informatieobjecten/{infoObjectId}/status',   'verb' => 'PATCH'],
    // Change document-access-exception: only named people and groups see this document (DqManageDocuments, Who can see this).
    ['name' => 'documentAccessException#update',  'url' => '/api/informatieobjecten/{infoObjectId}/access-exception', 'verb' => 'PUT'],
    ['name' => 'documentAccessException#destroy', 'url' => '/api/informatieobjecten/{infoObjectId}/access-exception', 'verb' => 'DELETE'],
    ['name' => 'case_documents#updateMetadata',       'url' => '/api/informatieobjecten/{infoObjectId}',          'verb' => 'PATCH'],
    ['name' => 'case_documents_download#downloadFile',         'url' => '/api/objects/{register}/{schema}/{objectId}/files/{fileId}/download', 'verb' => 'GET'],
    // The case page's download (signed-in user, clearance-gated, Range). It used to sit on the ZGW
    // URL below drcFile#download, which answered first and refused a user without a ZGW token.
    ['name' => 'case_documents_download#downloadZgwDocumenten','url' => '/api/informatieobjecten/{uuid}/download', 'verb' => 'GET'],

        // ORI Atom feeds REMOVED (ori-removal). Raadsinformatie is decidiq's
        // domain; these three routes moved to /apps/decidiq/feed/ori/*.
        // Deliberately no proxy and no redirect — a feed that silently answers
        // from a different app is worse than one that stops, because a
        // subscriber cannot tell it has moved.

        // The catalogue page's object types: the schemas in dossiq's own register.
    ['name' => 'catalogue#objectTypes', 'url' => '/api/catalogue/object-types', 'verb' => 'GET'],

        // The object types the Link object form on a case offers.
    ['name' => 'caseObjectTypes#index', 'url' => '/api/case-objects/types', 'verb' => 'GET'],

        // Case-configuration store (ADR-080). Consume-only: dossiq browses a
        // remote OpenRegister registry through AppHost's GenericStoreService and
        // installs locally. It never publishes, and it builds no registry URL of
        // its own — discovery belongs to the engine.
    ['name' => 'store#search',       'url' => '/api/store/items',                 'verb' => 'GET'],
    ['name' => 'store#install',      'url' => '/api/store/items/{slug}/install',  'verb' => 'POST', 'requirements' => ['slug' => '[a-z0-9][a-z0-9-]*[a-z0-9]']],
    ['name' => 'storePackage#index',   'url' => '/api/store/packages',              'verb' => 'GET'],
    [
        'name' => 'storePackage#install',
        'url' => '/api/store/packages/{id}/install',
        'verb' => 'POST',
        'requirements' => ['id' => '[a-z0-9][a-z0-9-]*[a-z0-9]'],
    ],
    ['name' => 'store#getSettings',  'url' => '/api/store/settings',              'verb' => 'GET'],
    ['name' => 'store#saveSettings', 'url' => '/api/store/settings',              'verb' => 'PUT'],
    // Also in OpenRegister's canonical table; declared here so it is visible
    // where this app's routes are read, and it overrides by name.
    ['name' => 'store#publish',      'url' => '/api/store/publish',               'verb' => 'POST'],

        // What a new instance starts with (starter-content-and-templates).
        // The literal `/api/starter/roles` paths sit BEFORE the `{schema}` and
        // `{caseTypeId}` wildcards, per the ordering note at the top of this
        // file: a wildcard declared first swallows the literal.
    ['name' => 'municipalRoleSet#roles',      'url' => '/api/starter/roles',                            'verb' => 'GET'],
    ['name' => 'municipalRoleSet#adoptRoles', 'url' => '/api/starter/roles/adopt',                      'verb' => 'POST'],
    ['name' => 'municipalRoleSet#undoRoles',  'url' => '/api/starter/roles/undo',                       'verb' => 'POST'],
    ['name' => 'starterContent#shipped',      'url' => '/api/starter/shipped/{schema}',                 'verb' => 'GET'],
    ['name' => 'starterContent#adoptShipped', 'url' => '/api/starter/shipped/{schema}/{id}/adopt',      'verb' => 'POST'],
    ['name' => 'starterContent#retire',       'url' => '/api/starter/case-types/{caseTypeId}/retire',   'verb' => 'POST'],
    ['name' => 'starterContent#restore',      'url' => '/api/starter/case-types/{caseTypeId}/restore',  'verb' => 'POST'],
    ['name' => 'starterContent#copyDomain',   'url' => '/api/starter/domains/{domainId}/copy',          'verb' => 'POST'],
    ['name' => 'starterContent#stepUsedBy',   'url' => '/api/starter/steps/{stepId}/used-by',           'verb' => 'GET'],
    ['name' => 'starterContent#deleteStep',   'url' => '/api/starter/steps/{stepId}',                   'verb' => 'DELETE'],
    ['name' => 'starterContent#saveStep',     'url' => '/api/starter/case-types/{caseTypeId}/steps',    'verb' => 'POST'],

        // Starting from something somebody prepared earlier.
    ['name' => 'templateStart#caseTemplates',      'url' => '/api/case-templates',                      'verb' => 'GET'],
    ['name' => 'templateStart#startFromTemplate',  'url' => '/api/case-templates/{templateId}/start',   'verb' => 'POST'],
    ['name' => 'templateStart#contentTemplates',   'url' => '/api/content-templates/{kind}',            'verb' => 'GET'],

        // A connection is tested from the screen that configures it.
    ['name' => 'connectionTest#testStufEndpoint', 'url' => '/api/connections/stuf/{endpointId}/test',   'verb' => 'POST'],

        // NOTE: dashboard#page (`/`) and the SPA catch-all (`/{path}`,
        // dashboard#catchAll) are supplied by Routes::standard(); both resolve to
        // dossiq's DashboardController, which implements them locally.
];

// Preferred path: the OpenRegister AppHost owns the canonical route table.
// `class_exists()` autoloads without fatalling when the class is unavailable.
if (class_exists('OCA\OpenRegister\AppHost\Routes') === true) {
    // Every unversioned API route is also served under /api/v1/, mostly by the same
    // route (/api{action}/...); see ApiPathAliases::withVersionedPaths(). Readers that
    // list paths read this declaration through ApiPathAliases::expanded().
    // `dashboard#publicPage` on /public/{path} serves the pages the manifest
    // declares public (the citizen status page); an OpenRegister without the
    // public-page builder keeps the plain table.
    if (method_exists('OCA\OpenRegister\AppHost\Routes', 'standardWithPublicPages') === true) {
        return (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->withVersionedPaths(\OCA\OpenRegister\AppHost\Routes::standardWithPublicPages($extra));
    }

    return (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->withVersionedPaths(\OCA\OpenRegister\AppHost\Routes::standard($extra));
}

// Fallback: openregister is not installed. Reproduce `Routes::standard()`
// locally — canonical routes first (minus any name `$extra` overrides), then
// `$extra`, then the SPA catch-all LAST so it never shadows a real route.
$canonicalRoutes = [
    ['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
    ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
    ['name' => 'settings#create', 'url' => '/api/settings', 'verb' => 'POST'],
    ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
    ['name' => 'settings#load', 'url' => '/api/settings/load', 'verb' => 'POST'],
    ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
    ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
    ['name' => 'metrics#index', 'url' => '/api/metrics', 'verb' => 'GET'],
    ['name' => 'health#index', 'url' => '/api/health', 'verb' => 'GET'],
];

$catchAllRoute = [
    'name'         => 'dashboard#catchAll',
    'url'          => '/{path}',
    'verb'         => 'GET',
    'requirements' => ['path' => '.+'],
    'defaults'     => ['path' => ''],
];

$extraNames = [];
foreach ($extra as $extraRoute) {
    if (isset($extraRoute['name']) === true) {
        $extraNames[(string) $extraRoute['name']] = true;
    }
}

$mergedRoutes = [];
foreach ($canonicalRoutes as $canonicalRoute) {
    if (isset($extraNames[$canonicalRoute['name']]) === true) {
        continue;
    }

    $mergedRoutes[] = $canonicalRoute;
}

$mergedRoutes   = array_merge($mergedRoutes, $extra);
$mergedRoutes[] = $catchAllRoute;

return (new \OCA\Dossiq\Middleware\Support\ApiPathAliases())->withVersionedPaths(['routes' => $mergedRoutes]);
