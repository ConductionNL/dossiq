# Tasks: legalised-from-a-linked-permit-case

- [x] 1. Schema fragment `lib/Settings/register.d/99-legalising-application.json` (caseType 1.74.0 `legalisesViolations`, resultType 1.2.0 `grantsRequest`), digests recorded.
- [x] 2. `CaseLegalisation` and `ViolationFacts` with PHPUnit tests.
- [x] 3. `ViolationFactsController` and route `GET /api/lhs/recommendations/{id}/violation` with a PHPUnit test (401, 404, answer).
- [x] 4. The card "The violation" reads the endpoint and shows Legalised and Application; en/nl strings.
- [ ] 5. Live: a seeded enforcement case linked to an open permit application shows "No, an application is pending" (live pass).
