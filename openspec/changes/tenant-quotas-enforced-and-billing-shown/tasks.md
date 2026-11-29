# Tasks: tenant-quotas-enforced-and-billing-shown

## 1. Enforcement

- [x] 1.1 `lib/Listener/QuotaConsumptionListener.php` on case create (OpenRegister object created on the case schema) calling `TenantQuotaService::consume($tenantId, 'cases')`, refusing past the hard limit of a `block` or `throttle` quota (OpenRegister answers a hook refusal with 422); registered in `lib/AppInfo/Registrar/SaasServiceRegistrar.php`. The check and count live in `lib/Service/QuotaGate.php`; the quota names are the existing `cases_per_month` and `active_users`.
- [x] 1.2 The same check on document upload and on user provisioning. User provisioning: a `tenantUser` create consumes `active_users` through the same listener, against OpenRegister's organisation `userQuota` (decision 272). Document upload: `DossierUploadHandler::uploadOne()` refuses past a blocking `storage_mb` limit and counts the stored file's size rounded up to whole MB; storage and users are standing totals the monthly reset leaves alone; repair step `MoveTenantQuotaLimitsOntoOrganisation` renames stored `storage_gb` rows and moves a row's user limit onto an organisation that has none.
- [x] 1.5 Quota card in `src/manifest.d/67-environment-organisations.json`: a "Cases this month" row read from the tenant's `cases_per_month` row (decision 272).
- [x] 1.3 Soft limit notice once per period through `INotificationManager`.
- [x] 1.4 `tests/Unit/Listener/QuotaConsumptionListenerTest.php`: under, at, past the limit; soft notice once.

## 2. Billing card

- [x] 2.1 Tenant detail page in `src/manifest.d/67-environment-organisations.json`: the billing card is the event list board DqTenant draws (Facturatie: date, event, amount), already on the page as `organisation-billing` and `organisation-billing-list`. The board draws no month picker or total, so none is added (decision 130).
- [x] 2.2 Header action `tenant-billing-run` (`POST .../billing/previous/run`, under More), admin only; the run is idempotent per tenant and month (`tests/Unit/Service/TenantBillingServiceTest.php`), and a run that exports nothing answers 409 with the reason.

## 3. Checks

- [x] 3.1 `tests/e2e/tenant-quota.spec.ts`: the refusal and the billing run.
  - Written, runs in nightly (`tests/e2e/tenant-quota.spec.ts`, #6685); not run here, the live pass owns it.
- [ ] 3.2 Live pass against board DqTenant with the example tenant Waterland.
  - 28 Nov 2026, sandbox (NC 34.0.6, MariaDB, OpenRegister main, dossiq + shillinq development): `tests/e2e/tenant-quota.spec.ts` 4/4 once the tenant lookups read past the organisation filter (before that the 501st case was accepted: the member's own tenantUser/tenantQuota rows, stamped with the administrator's organisation, were hidden while the tenant organisation was active, so no tenant bound). Board DqTenant still open: on a Waterland tenant the Quota card shows Cases this month 12 of 5000 with its meter, but Storage and Users without a limit or meter (their limits are read from the organisation; this sandbox's organisation had none) and no "Requests this hour" row the board draws; the board's build status records the page at 26.9 % (compdiff r45). Left for the pixel pass.
  - 29 Nov 2026, sandbox (NC 34.0.6, MariaDB, php -S with APCu, OpenRegister main ac28fe08, dossiq development, shillinq development), organisation "Gemeente Waterland" with quota 5000 cases (schema case) / 100 GB / 50 users / 5000 requests and a `cases_per_month` row: the Quota card now draws all four board rows, Zaken 0 van 5.000, Opslag 0 B van 100 GB, Gebruikers 1 van 50, Verzoeken dit uur 0 van 5.000, plus decision 272's Zaken deze maand. Two causes of yesterday's gaps: (a) the sandbox organisation had no limits; (b) without APCu OpenRegister measures no requests, so the row stays hidden (a sandbox cause: production runs APCu). Fixed here: the count meters printed 5000 where the board prints 5.000 (`format: number`). `tenant-quota.spec.ts` 3/4: the billing run is refused because shillinq's invoice-number lock key is longer than `oc_file_locks.key` (64), so on database locking the lock is never released (fixed in shillinq). Still open against the board: the Rollen en toewijzingen card, the Facturatie summary tiles and Facturen list, and the Beheerder name (no administrator in the sandbox).
- [ ] 3.3 `openspec/parity/capabilities.json` row 17.2: built when 1 and 2 are live.
