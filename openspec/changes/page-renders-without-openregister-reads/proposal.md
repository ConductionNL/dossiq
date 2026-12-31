# The page renders without reading OpenRegister

## Why

On the Zuiddrecht demo (Nextcloud 35.0.4, OpenRegister 2.2.0-dev.20261224160338, dossiq 0.5.0-dev.20261223124346) `GET /apps/dossiq/` took 131 s for a non-admin user (and was reported as HTTP 500 after about 30 s), while shillinq answered in 0.8 s.

`MyTeamInitialStateListener` provides the `me_team` initial state while dossiq's page renders. It calls `PrimaryTeamService::teamsOf()`, which searches the organisation roles in OpenRegister. On that instance a non-admin OpenRegister object list took over a minute and ended in HTTP 500 (`GET /apps/openregister/api/objects/1/1?_limit=1`: 66.7 s), and `GET /apps/dossiq/api/me/team` did not answer within 70 s, while dossiq's `GET /api/settings`, which reads no objects, answered in 0.7 s. So the page render waited on the slowest dependency it has, and every waiting render held a PHP worker.

## What changes

- `GET /api/me/team` keeps its answer per user in the distributed cache for ten minutes (`CarriedTeams`).
- `MyTeamInitialStateListener` carries that kept answer as `me_team` and never reads the organisation roles itself.
- With no kept answer the page carries nothing, and `src/services/myTeamSource.js` asks `GET /api/me/team` as it already does when the state is missing.

## Impact

- The first page load after the cache expires asks `GET /api/me/team` from the browser: one request more than before, after the page has rendered.
- A team change shows on the page within ten minutes, or at once in lists that ask the endpoint.
- No tenant configuration is needed. Without a distributed cache nothing is carried and the frontend always asks the endpoint.
