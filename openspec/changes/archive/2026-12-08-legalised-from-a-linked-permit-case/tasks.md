# Tasks: legalised-from-a-linked-permit-case

- [x] 1. Schema fragment `lib/Settings/register.d/99-legalising-application.json` (caseType 1.74.0 `legalisesViolations`, resultType 1.2.0 `grantsRequest`), digests recorded.
- [x] 2. `CaseLegalisation` and `ViolationFacts` with PHPUnit tests.
- [x] 3. `ViolationFactsController` and route `GET /api/lhs/recommendations/{id}/violation` with a PHPUnit test (401, 404, answer).
- [x] 4. The card "The violation" reads the endpoint and shows Legalised and Application; en/nl strings.
- [x] 5. Live: a seeded enforcement case linked to an open permit application shows "No, an application is pending" (live pass). Live 8 Dec 2026 (live-dossiq-1, NC 34.0.6 + OR main 820d8df6, dossiq development d8f93190): a case type flagged `legalisesViolations`, its open case 2026-4833 linked (`samenhang`) to an enforcement case with an LHS recommendation; `GET /api/lhs/recommendations/{id}/violation` answered `pending` with that case, and the card "The violation" on LhsRecommendationDetail read "Legalised: No, an application is pending" and "Application: 2026-4833" (linked).
