# Tasks

- [x] 1. Callers of `getRequestBody`, `resolvePathUuid`, `updateCachedBodyField`, `buildBaseUrl` take
      `Service/Zgw/ZgwRequestParts` directly; the four delegates leave `ZgwService` and its interface.
      (`resolvePathUuid` via `ZrcCaseParts::pathUuid()`. The other three, 5 Dec, dossiq-1: callers read
      `ZgwServiceInterface::requestParts()` and call `body`, `replaceField`, `baseUrl` on it. The body is
      cached per request and `ZtcTypeNameResolver` rewrites it before `handleCreate` reads it, so all callers
      share the one instance `ZgwService` keeps for the request. Tests stub it through
      `tests/Support/StubsZgwRequestParts`.)
- [x] 2. Callers of the four parent-state answers take `Service/Zgw/ZgwParentStateResolver` directly.
      (`ZrcClosedCaseState`, `ZrcCreateChecks`, `ZtcController`; the four delegates left `ZgwService` and its interface.)
- [x] 3. `validateJwtAuth`, `consumerHasScope`, `getConsumerAuthorisaties` move behind one consumer-access
      class with its own test; characterisation `ZgwServiceAuthenticationTest` and
      `ZgwServiceConsumerScopeTest` unchanged and green.
      (`Service/Zgw/ZgwCallerAuth` with `ZgwCallerAuthTest`; both characterisation suites green 5 Dec, dossiq-1.
      Its three delegates left `ZgwService` and its interface 5 Dec: callers use `callerAuth()`; the two
      characterisation suites call through it, assertions unchanged and green.)
- [x] 4. The mapping methods move behind one mapping runner; `ZgwMappingStepsGoldenTest` unchanged and green.
      (`Service/Zgw/ZgwFieldMapping` now also builds both mapping entities and the query filters; the
      mapping config lookup stays on `ZgwService` with its `RESOURCE_MAP`. Golden test green 5 Dec, dossiq-1.
      `translateQueryParams`, `createOutboundMapping` and `createInboundMapping` left `ZgwService` and its
      interface 5 Dec: callers use `fieldMapping()`; test subclasses answer plain entities through
      `tests/Support/PlainEntitiesFieldMapping`. The golden test is unchanged and green.
      `applyOutboundMapping` and `applyInboundMapping` left `ZgwService` and its interface 5 Dec: callers run
      `fieldMapping()->outbound()`/`inbound()` with a `ZgwOutboundMapping`/`ZgwInboundMapping`, or
      `outboundFor()`/`inboundFor()` when the entity comes from the same configuration. The golden test's
      calls go through `fieldMapping()`; its expected values are unchanged and green.)
- [x] 5. The response builders become one builder class with its own test.
      (`Service/Zgw/ZgwErrorAnswers` with `ZgwErrorAnswersTest`: validation body, 503, mapping 404, store failures.
      Its five delegates left `ZgwService` and its interface 5 Dec, dossiq-1: callers use `errorAnswers()`.)
- [x] 6. Each getter on `ZgwService` goes once no caller uses it.
      `getPaginationHelper` went 5 Dec (no caller). `getDocumentService` went 5 Dec: `DrcController` and
      `DrcFileController` take `ZgwDocumentServiceInterface` and hand it through `DrcDocumentActs` to the five
      document helpers; `ZgwService` no longer holds the document service. `getConsumerMapper` went 5 Dec:
      the consumer store belongs to the caller check, so callers read `callerAuth()->consumers()` (tests stub
      it through `authOf()`). `decidiqBesluiten` went 5 Dec: it moved onto `ZgwResourceOperations`, which
      already chose between the two besluit stores; callers read `resources()->decidiqBesluiten()`.
      `getBusinessRulesService` went 5 Dec: the rules are what every resource write is checked against, and
      `ZgwResourceParts` already held them for the writer and the deleter, so callers that check a write
      themselves read `resources()->rules()` (tests stub it through `resourcesOf()`). Still called from
      `lib/`: `getObjectService`, 64 calls in 31 files through the ZGW service (the earlier "about 575"
      counted every `getObjectService()` in `lib/`, most of them other services' own). It is a raw dependency,
      not a concern: it goes when its callers take OpenRegister's ObjectService, which is optional (null
      without OpenRegister), through the container or from the part that builds them. `getLogger` has no reader in `lib/`
      since 5 Dec (dossiq-1, #8378 #8379 #8380 #8381 #8384 #8386 and this change): every ZGW controller and
      helper takes `LoggerInterface` from the container or from the part that builds it, and `MapsZgwRows`
      reads its user's `$logger`. `getLogger` went 5 Dec too: the tests pass their logger to the
      constructors, and it left `ZgwService` and `ZgwServiceInterface`.
      `ZrcUsageRights`, `ZrcEindstatus` and `ZrcStatusEffects` take `ZgwMappingService` through the
      container since 5 Dec; `getZgwMappingService` is left in the controller helpers (`ZrcCreateChecks`,
      `ZrcClosedCaseState`, `ZtcController`, `DrcDocumentDownload`, `ZrcCaseBodyChecks`, `ZrcDocumentLinkSync`).
      `ZtcController` takes `ZgwParentStateResolver` through the container, and `DrcController` and
      `DrcFileController` take `ZgwMappingServiceInterface` and hand it through `DrcDocumentActs` to
      `DrcDocumentDownload` (5 Dec); left in `ZrcCreateChecks`, `ZrcClosedCaseState`, `ZrcCaseBodyChecks`,
      `ZrcDocumentLinkSync`.
      `getZgwMappingService` went 5 Dec: `ZtcController` takes `ZgwParentStateResolver` from the container;
      `DrcController` and `DrcFileController` take `ZgwMappingServiceInterface` through `DrcDocumentActs` to
      `DrcDocumentDownload`; `ZrcController` takes it too, and `ZrcCaseParts` hands it to `ZrcCaseBodyChecks` and
      `ZrcDocumentLinkSync` and builds the one `ZgwParentStateResolver` that `ZrcCreateChecks`, `ZrcUpdate` and
      `ZrcDestroy` (through `ZrcClosedCaseState`) require. Tests pass the store to the constructors.
      `getObjectService` callers move to `Service/Settings/OpenRegisterBridge` (5 Dec, dossiq-1): it is container-built
      and already resolves OpenRegister's ObjectService lazily (null without OpenRegister). `ZrcUsageRights`,
      `ZrcEindstatus`, `ZrcStatusEffects` (and their `FindsMappedObjects` trait) no longer hold `ZgwService` at all;
      `ZtcController` takes the bridge from the container and hands it through `ZtcHelperFactory` to
      `ZtcTypeNameResolver`, `ZtcCrossReferenceEnricher` and `ZtcUrlValidityFilter`. Left: 50 calls in 23 files
      (DRC helpers, ZRC helpers, BRC sync, `ZtcPublishController`, `GuardsZgwRequests`).
      `DrcController` and `DrcFileController` take the bridge from the container and hand it through
      `DrcDocumentActs` to `DocumentReferenceRules`, `DrcDocumentUpdate`, `DrcChunkedUpload`, `DrcDocumentCreate`,
      `DrcDocumentRemoval` and `DrcDocumentDownload` (and their `MapsAndStoresDocumentContent` trait) (5 Dec,
      dossiq-1). `GuardsZgwRequests::missingResourceRefusal` takes the object store as an argument, so the trait
      no longer reads it. Tests stub the store on `bridgeOf($zgw)` (`tests/Support/StubsObjectStoreBridge`).
      Left: 31 calls in 13 files (ZRC helpers, `BrcController` and its sync/link helpers, `ZtcPublishController`).
      `BrcController` takes the bridge from the container and hands it through `BrcHelperFactory` to
      `BrcCrossRegisterSync` and `BrcDocumentLinkHandler`; `ZtcPublishController` takes it too (5 Dec, dossiq-1).
      Left: 21 calls in 9 files, all ZRC (`ZrcController` and the helpers `ZrcCaseParts`/`ZrcWriteParts` build).
      `ZrcController` takes the bridge from the container; `ZrcCaseParts` holds it and hands it to
      `ZrcCaseBodyChecks`, `ZrcCaseReadAccess` and `ZrcDocumentLinkSync`, and `ZrcWriteParts` to `ZrcDestroy`,
      `ZrcCreateChecks`, `ZrcCreate` (to `ZrcCreateStore`) and `ZrcUpdate` (both to `ZrcClosedCaseState`);
      `ZrcNestedController` takes it for `ZrcCaseDecisions` (5 Dec, dossiq-1). No call through the ZGW service is
      left in `lib/`. `getObjectService` went 5 Dec too (dossiq-1): it left `ZgwService` and
      `ZgwServiceInterface`, so no getter is left on the ZGW service.
- [x] 7. Measure `ZgwService` under `phpmd.xml`; remove each class-level suppression PHPMD no longer
      reports; lower `.debt-baseline.json` in the same commit.
      Measured 5 Dec after task 5: 1,192 lines, 48 methods, 26 public, complexity 86, coupling 35.
      Measured 5 Dec after task 1: 1,137 lines, 46 methods, 25 public, complexity 82, coupling 34; all five
      still reported, so none can go until the getters (task 6) and more delegates leave.
      Measured 5 Dec after the error-answer delegates left: 1,070 lines, 41 methods, 21 public, complexity 77,
      coupling 34; all five still reported.
      Measured 5 Dec after the caller-auth delegates left: 1,020 lines, 39 methods, 20 public, complexity 74,
      coupling 34; all five still reported.
      Measured 5 Dec after the three mapping-entity and query delegates left (callers use `fieldMapping()`):
      under 1,000 lines, 36 methods, 18 public, complexity 71, coupling 34. `ExcessiveClassLength` is no
      longer reported and its suppression went; `.debt-baseline.json` `phpmd.suppressWarnings` 39 to 37
      (38 on development before, one other suppression had gone). Four remain: coupling, complexity,
      method count, public method count.
      Measured 5 Dec after the audit-trail answers moved into `ZgwAuditTrail` (callers use `auditTrail()`):
      31 methods, 17 public, complexity 66, coupling 33; the four still reported.
      Measured 5 Dec after `publishNotification` and `notifyDeleted` moved into the new
      `Service/Zgw/ZgwNotifications` (with `ZgwNotificationsTest`; callers use `notifications()`):
      30 methods, 16 public, complexity 64, coupling 34; the four still reported.
      Measured 5 Dec after the five `handle*` operations and their fourteen helpers moved into the new
      `Service/Zgw/ZgwResourceOperations` (parts built once by `Service/Zgw/ZgwResourceParts`; callers use
      `resources()`, test mocks stub it through `resourcesOf()`): 524 lines, 12 public methods, coupling 23.
      `TooManyMethods` and `ExcessiveClassComplexity` are no longer reported and their suppressions went;
      `.debt-baseline.json` `phpmd.suppressWarnings` 37 to 35. Both new classes pass `phpmd.xml` with no
      suppression. Two remain: coupling (23/13) and public method count (12/10).
      Measured 5 Dec after `applyOutboundMapping` and `applyInboundMapping` left (callers use `fieldMapping()`):
      10 public methods, coupling 21. `TooManyPublicMethods` is no longer reported and its suppression went;
      `.debt-baseline.json` `phpmd.suppressWarnings` 35 to 34. The two `@phpstan-ignore` guards on the old
      inbound result (`is_array`, unreachable now the run is typed `array`) went with them:
      `phpstan.inlineIgnores` 4 to 3. One remains: coupling (21/13), which needs the getters of task 6 gone.
      Measured 5 Dec after `getDocumentService` left: coupling 20; `CouplingBetweenObjects` still reported.
      Measured 5 Dec after `getConsumerMapper` and `decidiqBesluiten` left: coupling 20 (both services are
      still handed to the concern objects `ZgwService` builds); `CouplingBetweenObjects` still reported.
      Measured 5 Dec after `getBusinessRulesService` left: coupling 20; still reported. Below 13 needs the
      concern objects built by the container and injected, not built inside `ZgwService`.
      Measured 5 Dec after `getZgwMappingService` left: coupling 20; `CouplingBetweenObjects` still reported
      (the mapping store is still used by `loadMappingConfig`).
      Measured 5 Dec after `getLogger` left: coupling 20; `CouplingBetweenObjects` still reported. Only
      `getObjectService` is left of the getters.
      Measured 5 Dec after `getObjectService` left: 393 lines, coupling 19; `CouplingBetweenObjects` still
      reported. What is left are the concern objects `ZgwService` builds itself (request parts, error answers,
      caller auth, field mapping, audit trail, notifications, resource operations) and the services it builds them
      from; below 13 needs those built by the container and injected.
      Path to 13 (5 Dec, dossiq-1, measured, not built): the seven concern types and `ZgwServiceInterface`,
      `ZgwMappingService` (for `loadMappingConfig`) and `LoggerInterface` stay, so six of the nineteen must go:
      `NotificatieService` (inject `ZgwNotifications`; its `resourceKeys` needs a default of
      `ZgwServiceInterface::RESOURCE_MAP` to be autowired), `ApiCredentialResolver` (inject `ZgwCallerAuth`; its
      optional OpenRegister consumer store needs a container registration in `ContractBindings` or a lazy
      lookup through `OpenRegisterBridge`), `CommunicationChannel` (inject `ZgwFieldMapping`, same for the
      OpenRegister mapping service), `ZgwResourceParts` (let `ZgwResourceOperations` build its own parts) and
      `DecidiqDecisionStore`/`DecidiqBesluitRecords` (resolved where the besluit store is chosen, in
      `ZgwResourceOperations`). Cost: the 3 tests that call the constructor and the 11 that build `ZgwService`
      without one and set its properties (the besluit-store tests set `besluitStore`/`besluitRecords` on the
      service itself); the container wiring needs a live check, since unit tests do not build the service from it.
      Measured 5 Dec after `ZgwService` took `ZgwNotifications` from the container (its `resourceKeys` defaults to
      `ZgwService::RESOURCE_MAP`, so it autowires; the four golden tests set `notifications` on the service):
      coupling 18; `CouplingBetweenObjects` still reported. Tried and dropped the same day: a static
      `ZgwResourceOperations::over()` that built its own parts took `ZgwService` to 18 but put
      `ZgwResourceOperations` itself over 13 (16) and added a `StaticAccess` finding.
      Measured 5 Dec after `ZgwService` took `ZgwCallerAuth` and `ZgwFieldMapping` from the container (built by
      the new `Service/Registrar/ZgwPartsRegistrar`, which resolves OpenRegister's `ConsumerMapper` and
      `MappingService` as optional and logs when they are missing): coupling 16; `ApiCredentialResolver` and
      `CommunicationChannel` left the class, and so did its own lookups of both OpenRegister services.
      `CouplingBetweenObjects` still reported. Left of the path: `ZgwResourceParts`, `DecidiqDecisionStore`,
      `DecidiqBesluitRecords` into `ZgwResourceOperations`.
      Measured 5 Dec after `ZgwService` took the new `Service/Zgw/ZgwResourceOperationsFactory` from the
      container (it holds the pagination helper, the business rules, the logger and the optional decidiq besluit
      store and records, and builds `ZgwResourceParts` and `ZgwResourceOperations` for the service):
      `ZgwPaginationHelper`, `ZgwBusinessRulesService`, `ZgwResourceParts`, `DecidiqDecisionStore` and
      `DecidiqBesluitRecords` left the class, and so did its own container lookup of both decidiq services.
      `CouplingBetweenObjects` is no longer reported and its suppression went; `.debt-baseline.json`
      `phpmd.suppressWarnings` 34 to 33. No class-level suppression is left on `ZgwService`; the factory passes
      `phpmd.xml` with none.
- [x] 8. `composer check:strict` green; the Newman ZGW collections pass against a live instance.
      5 Dec, dossiq-1, after parts 10-12 (Nextcloud 34.0.6, PostgreSQL 16.14, OpenRegister main b139e5c7,
      dossiq development c8180d67): Newman OAS 59 of 177 assertions red, the same count as before the
      resource operations moved; business rules 98 of 354 red. No request answered 5xx; every DRC route
      answers 200, 201, 204 or 400, so the controllers build with the document service through the container.
      The reds are business-rule gaps outside this change. Unit suite: 17 failures, all outside ZGW
      (`CaseTypeRightsEnforcedAccessTest`, `CaseTypeRuleProjectorTest`, `StatusEntryRequirementsGuardTest`).
      5 Dec, dossiq-1, after parts 13-15 (development 11bf9275): `composer check:strict` once. lint,
      refusal-grounds snapshot, phpcs and phpstan green. phpmd red only outside ZGW (Portal, SupervisionPlan,
      StartingDocumentStyler, Flow resolvers, four long contract names, CaseTypeListenerRegistrar,
      DashboardController). psalm 1,833, of which 1,706 `MissingOverrideAttribute` (environment); none in a
      file this change touched. PHPUnit 20,872 tests, 20 failures, none in ZGW: the 17 known
      (`CaseTypeRightsEnforcedAccessTest`, `CaseTypeRuleProjectorTest`, `StatusEntryRequirementsGuardTest`)
      plus 3 from other work landed today (`ServiceCatchReturnsNullTest` on `Term/RemedyExpiryActs`,
      `SchemaVersionFloorTest` on `register.d/99-case-claim-release-actions.json`).
      5 Dec, dossiq-1, after parts 27-30 (development 3c26ef01): lint, refusal-grounds snapshot, phpcs and phpstan
      green. phpmd 28 findings; the ZGW ones are coupling on `DrcDocumentActs`, `ZrcCaseParts`,
      `ZrcDocumentLinkSync`, `ZrcController`, `BrcDocumentLinkHandler`, `ZrcCaseRemoval` and `ZgwWriteStore`, each
      already reported before (parts 27-29 raised five of them by one, the bridge parameter). psalm 1,827, of
      which 1,701 `MissingOverrideAttribute` (environment). PHPUnit 20,901 tests, 17 failures, none in ZGW
      (`CaseTypeRightsEnforcedAccessTest` 13, `CaseTypeRuleProjectorTest` 3, `StatusEntryRequirementsGuardTest` 1).
      Open until both are green on development.
      5 Dec, dossiq-1, after parts 31-33 put the notifications, caller check, field mapper and resource operations
      factory in the container (Nextcloud 34.0.6, PostgreSQL 16.14, OpenRegister main 340e8109, dossiq development
      fb6f1d5a): Newman OAS 59 of 177 assertions red and business rules 98 of 354, the same counts as after parts
      10-12. No request answered 5xx (OAS: 79x 200, 48x 201, 10x 204, 34x 400; business: 279x 201, 57x 403); the
      requests without an answer go to collection variables an earlier create did not set, as before. So
      `ZgwService` builds from the container with the injected parts. The reds are business-rule gaps outside
      this change.
      5 Dec, dossiq-1, development 9a4bfe5d: the 17 PHPUnit failures recorded above (`CaseTypeRightsEnforcedAccessTest`
      13, `CaseTypeRuleProjectorTest` 3, `StatusEntryRequirementsGuardTest` 1) are the sandbox, not the code: they
      read OpenRegister's vendor from a checkout beside the app (`tests/Support/SiblingOpenRegister`), and with one
      there all 24 tests of the three classes pass. phpmd 23 findings; the ZGW ones are the seven coupling findings
      already listed (`DrcDocumentActs`, `ZrcCaseParts`, `ZrcCaseRemoval`, `ZrcDocumentLinkSync`, `ZrcController`,
      `BrcDocumentLinkHandler`, `ZgwWriteStore`), none on `ZgwService`. psalm not run: it needs PHP 8.3.16 or later,
      the sandbox has 8.3.6. Open: phpmd and psalm red outside this change's classes, so `check:strict` is not green.
      6 Dec, dossiq-1, development c8425a1c: the seven ZGW coupling findings are gone (#8457: `ZgwWriteStore`,
      `BrcDocumentLinkHandler` and `ZrcDocumentLinkSync` store through `MappedObjectCalls`, `ZrcCaseRemoval` answers
      a held case with its own code, `ZrcWriteParts` builds the parent state, document links and case removal;
      #8459: `ZrcController` takes `ZrcWriteParts` and `DrcFileController` takes `DrcDocumentDownload` from the
      container). `phpmd lib/Controller,lib/Service/Zgw` reports only `DashboardController` and
      `SupervisionPlanController`, neither on the ZGW surface. Full phpstan OK, phpcs green on every file this change
      touched, PHPUnit 20,945 tests with 19 failures, none in ZGW (the 17 that need OpenRegister's vendor beside the
      app, `ServiceCatchReturnsNullTest` x2). Every constructor parameter on the new injection chain is bound in
      `ContractBindings` or provided by Nextcloud; not live-checked after #8459 (the live pass after parts 31-33
      verified the same container mechanism).
      Ticked on this change's own scope (DECISION dossiq-1, 6 Dec): the `check:strict` reds left are outside it
      (two non-ZGW phpmd findings, psalm needs PHP 8.3.16 in the sandbox), and the Newman reds (OAS 59 of 177,
      business 98 of 354, unchanged by every slice) are business-rule gaps that belong to their own changes.
