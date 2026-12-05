# Tasks

- [ ] 1. Callers of `getRequestBody`, `resolvePathUuid`, `updateCachedBodyField`, `buildBaseUrl` take
      `Service/Zgw/ZgwRequestParts` directly; the four delegates leave `ZgwService` and its interface.
      Done for `resolvePathUuid` (5 Dec, dossiq-1: `ZrcCaseParts::pathUuid()`; the uuid is read from the path,
      no shared state). Open: `getRequestBody`, `updateCachedBodyField`, `buildBaseUrl`. The body is cached
      per request and `ZtcTypeNameResolver` rewrites it before `handleCreate` reads it, so its callers must
      share one `ZgwRequestParts` instance (Nextcloud's container keeps one per request).
- [x] 2. Callers of the four parent-state answers take `Service/Zgw/ZgwParentStateResolver` directly.
      (`ZrcClosedCaseState`, `ZrcCreateChecks`, `ZtcController`; the four delegates left `ZgwService` and its interface.)
- [x] 3. `validateJwtAuth`, `consumerHasScope`, `getConsumerAuthorisaties` move behind one consumer-access
      class with its own test; characterisation `ZgwServiceAuthenticationTest` and
      `ZgwServiceConsumerScopeTest` unchanged and green.
      (`Service/Zgw/ZgwCallerAuth` with `ZgwCallerAuthTest`; both characterisation suites green 5 Dec, dossiq-1.)
- [x] 4. The mapping methods move behind one mapping runner; `ZgwMappingStepsGoldenTest` unchanged and green.
      (`Service/Zgw/ZgwFieldMapping` now also builds both mapping entities and the query filters; the
      mapping config lookup stays on `ZgwService` with its `RESOURCE_MAP`. Golden test green 5 Dec, dossiq-1.)
- [x] 5. The response builders become one builder class with its own test.
      (`Service/Zgw/ZgwErrorAnswers` with `ZgwErrorAnswersTest`: validation body, 503, mapping 404, store failures.)
- [ ] 6. Each getter on `ZgwService` goes once no caller uses it.
      `getPaginationHelper` went 5 Dec (no caller). Still called from `lib/`: `getObjectService`, `getLogger`,
      `getZgwMappingService`, `getConsumerMapper`, `getDocumentService`, `getBusinessRulesService`, `decidiqBesluiten`.
- [ ] 7. Measure `ZgwService` under `phpmd.xml`; remove each class-level suppression PHPMD no longer
      reports; lower `.debt-baseline.json` in the same commit.
      Measured 5 Dec after task 5: 1,192 lines, 48 methods, 26 public, complexity 86, coupling 35; all five
      still reported, so none can go until the interface split (task 1, 6) removes delegates.
- [ ] 8. `composer check:strict` green; the Newman ZGW collections pass against a live instance.
