# tests/postman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/postman`) against a clean
Nextcloud 34 with openregister main. A collection here seeds what it needs itself
and passes on such an instance; nothing here may depend on demo data.

Other collections stay where they are, each with its `@newman exclude` reason:
the ZGW compliance suites in `data/`, the local live-pass suites in `tests/newman/`
and `tests/integration/`.

## dossiq-api-read.postman_collection.json

Every GET route in `appinfo/routes.php` that no other CI-run collection calls,
one folder per controller. Each route gets:

- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404, 400 or 403 "you may not read
  this case").
- an anonymous call that must be refused (401/403) and must not return data.
  The public routes (`/api/health`, `/api/openapi.json`, `/api/zgw/openapi`,
  `/api/subsidies/register/export`, `/api/public/...`) assert their anonymous
  answer instead.
- a non-admin call that must answer 403, where the route is admin-only.

`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Basic auth with the login password costs a slow
password hash per request, an app password does not, which keeps the requests
inside the request budget (`tests/performance/budget.json`).

Left out, and why (measured on a clean NC34 + PG16, 7 Dec 2026):

| Route | Why |
|---|---|
| `GET /api/appointments/timeslots` | answers 500: `AppointmentService::getBackend()` throws a RuntimeException when no JCC/Qmatic backend is configured; it should answer a JSON 4xx/503. Add it once fixed. |
| `GET /api/ai/audit/export` | CSV download, not JSON |
| `GET /api/metrics` | Prometheus text, not JSON |
| `GET /api/zgw/{api}/openapi.yaml` | YAML; the JSON index `/api/zgw/openapi` is covered |
| `GET /api/cases/{id}/woo/delivered-sets/{setId}/items/{index}[/{side}]` | needs a real delivered Woo set; an unknown one answers an empty 404 |

POST, PUT, PATCH and DELETE routes are the next collection.
