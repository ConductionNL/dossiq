---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# unit-test-coverage Specification

## Purpose
Ensures the Dossiq backend is covered by automated tests: every PHP service and controller class has a matching PHPUnit test exercising construction, main methods, and error handling, and a Newman/Postman collection validates the end-to-end ZGW API workflow. A coverage threshold of at least 75% of source files having a corresponding test guards against untested code reaching production.
## Requirements
### Requirement: Service unit test coverage
Every PHP service class in lib/Service/ SHALL have a corresponding PHPUnit test file in tests/Unit/Service/ with at least 3 test methods covering constructor instantiation, main public methods, and error handling.

#### Scenario: ZgwMappingService tests
@e2e exclude covered by tests/Unit/Service/ZgwMappingServiceTest.php::testGetMappingReturnsNullWhenEmpty and tests/Unit/Service/ZgwMappingServiceTest.php::testGetMappingReturnsDecodedConfig and tests/Unit/Service/ZgwMappingServiceTest.php::testSaveMappingPersistsJson (phpunit)
- **WHEN** ZgwMappingServiceTest is executed
- **THEN** it SHALL verify getMapping returns null for missing keys, returns decoded array for valid JSON, and saveMapping persists JSON via IAppConfig

#### Scenario: ZgwPaginationHelper tests
@e2e exclude covered by tests/Unit/Service/ZgwPaginationHelperTest.php::testSinglePageHasNoNextOrPrevious and tests/Unit/Service/ZgwPaginationHelperTest.php::testFirstPageHasNextButNoPrevious and tests/Unit/Service/ZgwPaginationHelperTest.php::testMiddlePageHasBothNextAndPrevious (phpunit)
- **WHEN** ZgwPaginationHelperTest is executed
- **THEN** it SHALL verify wrapResults produces correct ZGW HAL format with count, next, previous, and results fields

#### Scenario: ZgwDocumentService tests
@e2e exclude covered by tests/Unit/Service/ZgwDocumentServiceTest.php::testInvalidBase64IsRefused (phpunit)
- **WHEN** ZgwDocumentServiceTest is executed
- **THEN** it SHALL verify storeBase64 throws InvalidArgumentException for invalid content, storeRaw stores content via IRootFolder, and fileExists returns boolean correctly

#### Scenario: ZgwBusinessRulesService tests
@e2e exclude covered by tests/Unit/Service/Zgw/ZgwRulesDispatcherGoldenTest.php::testEachRouteReachesItsRules (phpunit)
- **WHEN** ZgwBusinessRulesServiceTest is executed
- **THEN** it SHALL verify the dispatcher delegates to the correct per-register rules service based on zgwApi parameter

#### Scenario: ZgwBrcRulesService tests
@e2e exclude covered by tests/Unit/Service/ZgwBrcRulesServiceTest.php::testBesluittypeListingTheZaaktypePasses and tests/Unit/Service/ZgwBrcRulesServiceTest.php::testUnrelatedZaaktypeAndBesluittypeAreRefused (phpunit)
- **WHEN** ZgwBrcRulesServiceTest is executed
- **THEN** it SHALL verify BRC business rule validation methods return valid/invalid results with appropriate status codes

#### Scenario: ZgwDrcRulesService tests
@e2e exclude covered by tests/Unit/Service/ZgwDrcRulesServiceTest.php::testCreateDefaultsWithoutContext and tests/Unit/Service/ZgwDrcRulesServiceTest.php::testDraftInformatieobjecttypeIsRefused and tests/Unit/Service/ZgwDrcRulesServiceTest.php::testLockRules (phpunit)
- **WHEN** ZgwDrcRulesServiceTest is executed
- **THEN** it SHALL verify DRC business rule validation for document creation and lock validation

#### Scenario: ZgwZtcRulesService tests
@e2e exclude covered by tests/Unit/Service/ZgwZtcConceptRulesTest.php::testAPublishedTypeRefusesChanges and tests/Unit/Service/ZgwZtcConceptRulesTest.php::testAConceptTypeAcceptsChanges and tests/Unit/Service/ZgwZtcRulesServiceTest.php::testValidatePublishFailsWithNoFinalStatus (phpunit)
- **WHEN** ZgwZtcRulesServiceTest is executed
- **THEN** it SHALL verify ZTC business rule validation for catalogi resources including concept protection

#### Scenario: NotificatieService tests
@e2e exclude covered by tests/Unit/Service/NotificatieServiceEdgesTest.php::testAFailingDeliveryRequestIsLogged and ::testObjectRowsAndFallbackIdsAreDeliveredWithTheWholeNotification (phpunit)
- **WHEN** NotificatieServiceTest is executed
- **THEN** it SHALL verify publish() logs warnings on delivery failure and constructs correct notification payloads

#### Scenario: ZgwService tests
@e2e exclude covered by tests/Unit/Service/ZgwResourceMapConsistencyTest.php::testEveryRoutedResourceHasADefaultMapping (phpunit)
- **WHEN** ZgwServiceTest is executed
- **THEN** it SHALL verify RESOURCE_MAP constant structure and that service can be constructed with mocked dependencies

### Requirement: Controller unit test coverage
Every PHP controller class in lib/Controller/ SHALL have a corresponding PHPUnit test file in tests/Unit/Controller/ with at least 3 test methods covering constructor, success paths, and error responses.

#### Scenario: DashboardController tests
@e2e exclude covered by tests/Unit/Controller/DashboardControllerContractTest.php::testPageRendersTheDossiqIndexTemplateAsAUser (phpunit)
- **WHEN** DashboardControllerTest is executed
- **THEN** it SHALL verify page() returns a TemplateResponse with the correct template name

#### Scenario: HealthController tests
@e2e exclude covered in part by tests/Unit/Controller/HealthControllerCoverageTest.php::testTheProbeIsPinnedToDossiq (phpunit): the endpoint answers a JSONResponse for the dossiq app id; the 200 and error status codes are decided by the AppHost engine in OpenRegister and are tested there
- **WHEN** HealthControllerTest is executed
- **THEN** it SHALL verify the health check endpoint returns JSONResponse with status 200 on success and appropriate error status on failure

#### Scenario: MetricsController tests
@e2e exclude covered by tests/Unit/Controller/MetricsControllerTest.php::testAnAllowedRequestGetsTheMetrics (phpunit): index() answers a text/plain TextPlainResponse whose body is the Prometheus exposition
@e2e exclude covered by tests/Unit/Controller/MetricsControllerTest.php::testAnAllowedRequestGetsTheMetrics (index() answers a TextPlainResponse with the Prometheus text) (phpunit); the Prometheus Content-Type header is set by OpenRegister's GenericMetricsController and asserted there, in ConductionNL/openregister tests/Unit/AppHost/Controller/GenericMetricsControllerTest.php::testRendersCallingAppManifestAsPrometheusText (phpunit)
- **WHEN** MetricsControllerTest is executed
- **THEN** it SHALL verify index() returns TextPlainResponse with Prometheus content type header

#### Scenario: SettingsController tests
@e2e exclude covered by tests/Unit/Controller/SettingsControllerReadTest.php::testAnAdminGetsTheFullSettings (phpunit)
- **WHEN** SettingsControllerTest is executed
- **THEN** it SHALL verify settings CRUD operations delegate to SettingsService and return JSONResponse

#### Scenario: ZgwMappingController tests
@e2e exclude covered by tests/Unit/Controller/ZgwMappingControllerTest.php::testIndexListsTheMappings and tests/Unit/Controller/ZgwMappingControllerTest.php::testShowAnswersTheMappingOrSaysNoneIsConfigured and tests/Unit/Controller/ZgwMappingControllerTest.php::testUpdateSavesTheParametersWithoutTheRouteKeys (phpunit)
- **WHEN** ZgwMappingControllerTest is executed
- **THEN** it SHALL verify index() returns mapping list, show() returns single mapping, and update() persists changes

#### Scenario: ZGW register controller tests (ZrcController, ZtcController, DrcController, BrcController, NrcController, AcController)
@e2e exclude covered in part by tests/Unit/Controller/ZrcControllerWriteGateTest.php, ZtcControllerShowUpdateTest.php, DrcControllerIndexTest.php, NrcControllerWriteTest.php (phpunit, new: the JWT and scope gates of each controller's writes and reads that had no test, and the delegation of Nrc create, update and destroy and of Ztc update) and by the existing ZrcController*, ZtcControllerCoverageTest, DrcController*, BrcControllerTest, NrcController* and AcController* tests, which cover the rest of index, create, show, update and destroy for each of the six controllers. Spec drift: the controllers delegate to the ZGW service's resource operations, the object store and the Zrc and Drc support classes, not to a single ZgwService call, and the Ac controller answers from the application mapper. Each new test was seen failing with its scope name or flag changed.
- **WHEN** each ZGW register controller test is executed
- **THEN** it SHALL verify index/create/show/update/destroy methods delegate to ZgwService and return JSONResponse

### Requirement: Newman API test collection
A Newman/Postman collection SHALL exist at tests/newman/ that tests the main ZGW API workflow endpoints.

#### Scenario: ZGW workflow collection exists
@e2e exclude covered by tests/Unit/Architecture/TestSuiteShapeTest.php::testTheNewmanFolderHoldsACollectionAndAnEnvironment (phpunit)
- **WHEN** the tests/newman/ directory is inspected
- **THEN** it SHALL contain a Postman collection JSON file and an environment JSON file

#### Scenario: Collection covers ZGW CRUD flow
- **WHEN** the Newman collection is executed against a running environment
- **THEN** it SHALL test creating a catalogus, zaaktype, zaak, status, and document in sequence with response validation

### Requirement: Test file coverage threshold
The ratio of PHP files with corresponding test files SHALL be at least 75%.

#### Scenario: Coverage count
@e2e exclude covered by tests/Unit/Architecture/TestSuiteShapeTest.php::testMostSourceClassesHaveATest (phpunit)
- **WHEN** test files in tests/Unit/ are counted against source files in lib/
- **THEN** at least 33 of the 42 PHP source files SHALL have a corresponding test file

