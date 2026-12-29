# Tasks: multi-tenancy-helpers-that-exist

- [x] 1 Decide per helper: `isUserInTenant` and `getTenantStatus` are removed from the spec (no caller, decided in refinement); `isPlatformAdmin` stays, and membership is described as `TenantAuthenticationService::isMemberOf`, its successor.
- [x] 2 Open this change with the updated REQ-005 scenarios, and sync it into `openspec/specs/multi-tenancy/spec.md`.
- [x] 3 Link every scenario to its passing unit test, and move the `@spec` anchors to the renamed heading.
