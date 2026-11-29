# Tasks: resident-start-points-have-a-page

Kind: code. Board canon: `MijnOverzicht` ("Wat kan ik regelen" between the open questions and the
running cases) and `WooVerzoek` (the request form on a page of its own), design-system
`screens-src/zuiddrecht/`.

## 1. Start points

- [x] 1.1 `lib/Portal/PortalPages.php`: `forResident()` adds a page per start point no page offers
  (`startPages()`, `isStartPoint()`, `offeredActions()`), and the overview a `cta` page tile after
  the tasks block (REQ-RSP-001).
  - `tests/Unit/Portal/ResidentStartPointsTest.php`
  - `tests/Unit/Portal/PortalContributionProviderTest.php`, `tests/Unit/Portal/PortalCasePageTest.php`
    updated to the fifth page and the tile.

## 2. Handling team

- [x] 2.1 `lib/Settings/register.d/81-woo-verzoek.json`: `handling.defaultGroup: behandelaars`, case
  type object 1.4.6; `lib/Settings/dossiq_register.json` 0.20.42 (REQ-RSP-002).
  - `tests/Unit/Settings/WooCaseTypeHandlingTeamTest.php`

## 3. Live

- [x] 3.1 After merge, on an upgraded instance: a non-admin account in `behandelaars` lists an
  unassigned Woo request; a resident without a dossier opens the tile and sends a request.
  - 28 Nov (own NC 34 + MariaDB, OpenRegister main 4d96808d, dossiq 0.4.47 upgraded to development,
    portaliq development): the resident half passes. A citizen dev session on the default organisation gets
    the overview's `cta` tile to the page `startWooVerzoekAlgemeen`, the create answers 200, and the case is
    under Mijn zaken. The staff half passes only until OpenRegister's `GroupRightsReconciler` runs: right
    after the upgrade `InstallShippedPackages`' second import wiped the team rule (fixed in this PR, proven
    on a second 0.4.47 upgrade). OpenRegister's reconciler (REQ-RAH-003) strips it again after any app's import
    and hourly, because the projected team rules are not in `declared_group_rights_dossiq`. That is queued
    as a question for Ruben. Tick this task after it is resolved.
  - 29 Nov (own NC 34.0.6 + MariaDB, OpenRegister main a55c0826 with openregister#11404, dossiq development
    + this PR): resolved. `CaseTeamAccessProjector` declares its block through `RuntimeGroupRightsInterface`.
    Before: the reconciler (`GroupReconcilerJob`) took the case schema's team rules from 2 to 0. After
    `occ maintenance:repair` with this PR, `runtime_group_rights_dossiq` holds the case block, the reconciler
    leaves both team rules (`behandelaars`, `dossiq-sociaal-domein`), and a non-admin `behandelaars` account
    lists an unassigned Woo request (case type `woo-verzoek`) before and after the reconciler runs.
