# A ZGW consumer without a user is named to the administrator

## Why

OpenRegister's change `rbac-default-authenticated` makes a schema without its own rule readable by signed-in callers only. Its Task 3 (the flip) waits on dossiq's ZGW reads. Measured on development 12424dd5: `ZgwAuthMiddleware` refuses a call without a credential (401), and `ApiCredentialResolver::bindConsumerUser` runs every resolved call as its consumer's Nextcloud user. So a ZGW call reads anonymously only when its consumer has no user, an unknown user or a disabled one. ZGW reads that run outside a request already pass `_rbac: false` (`ZtcTypeNameResolver`, `ZgwRuleLookups`, `BrcCrossRegisterSync`, `BrcDecisionDeletion`).

## What changes

- A setup check, "Dossiq API consumers", names every OpenRegister consumer without a usable user and tells the administrator to link an enabled user on OpenRegister's API keys screen. It warns, it never blocks a call.
- Requirement REQ-PAA-05 in `public-api-access`.

## Impact

- dossiq's half of the migration path before the flip: an operator sees which consumers would stop reading, and fixes them before upgrading. integriq's self-authenticating endpoints remain the other half.
