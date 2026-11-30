# Tasks: case-access-card-lists-team-and-group-grants

## 0. Dependencies
- [x] 0.1 openregister `an-object-lists-its-grants-with-their-origin` merged: `GET /api/objects/{r}/{s}/{id}/grants` and the `readGrants` verb
- [x] 0.2 nextcloud-vue record list `sections` (one card, several sources) and `meta.cases` with `op: contains` (design D-5)
  - In @conduction/nextcloud-vue 2.181.0 (`CnRecordListWidget` `sections`, `meta.cases`, the `contains` operator), the version package-lock.json already pins; the card's vitest passes on it.
- [x] 0.3 people-tab-access-card merged (the card this change extends)

## 1. Who may read a case's grants
- [x] 1.1 `lib/Settings/register.d/99-case-grants-read.json`: `readGrants` on the case schema, the assignee match and the background service (design D-4)
- [x] 1.2 `CaseTeamAccessProjector` carries `readGrants` through a recompute; unit test beside its existing tests

## 2. The card (manifest config, `src/menu-layout.simple.json`)
- [x] 2.1 `case-access-card` moves to `sections`: the link section unchanged, then a grants section over `/apps/openregister/api/objects/dossiq/case/@objectId/grants?principalTypes=user,group`, `responsePath` `results`
- [x] 2.2 Avatar: `AccountGroup` icon for `principal.type` `group`, initials of `principal.displayName` for `user`, 32px (register `AccountGroup` in `src/icons.js` if absent)
- [x] 2.3 Title `{principal.displayName}`; origin line from `meta.cases` per design D-3; pill `Expires {expiresAt|date}` when set; no row action
- [x] 2.4 Hide `dossiq-background-service` by `principal.id`
- [x] 2.5 Section texts: empty "Nobody else has access to this case", 403 "Only the people this case is assigned to can see who has access", 500 "Could not read who has access"
- [x] 2.6 The card's `_note` names the board rows and this change

## 3. Strings (en source, nl in `l10n/nl.json` and `l10n/nl.js`)
- [x] 3.1 "via the case type" / "via het zaaktype"
- [x] 3.2 "via the role {role}" / "via de rol {role}"
- [x] 3.3 "via a rule on all cases" / "via een regel op alle zaken"
- [x] 3.4 "shared by {name}" / "gedeeld door {name}"; "shared by a former user" / "gedeeld door een oud-gebruiker"
- [x] 3.5 "via the main case, shared by {name}" / "via de hoofdzaak, gedeeld door {name}"
- [x] 3.6 "owner of the case" / "eigenaar van de zaak"
- [x] 3.7 "Nobody else has access to this case" / "Niemand anders heeft toegang tot deze zaak"
- [x] 3.8 "Only the people this case is assigned to can see who has access" / "Alleen de mensen aan wie deze zaak is toegewezen zien wie toegang heeft"
- [x] 3.9 "Could not read who has access" / "Kon niet lezen wie toegang heeft"

## 4. Tests
- [x] 4.1 vitest `tests/vitest/caseAccessCardBoard.spec.js`: the grants section's source, row fields and origin cases
- [x] 4.2 Example data: on the Lindelaan case, the handling team "Team Woo en informatie" through its case type, and a share by Pieter Jansen with "Juridische zaken" (DATA)
  - Done: the share by Pieter Jansen with Juridische zaken, `lib/Settings/example-sets/zuiddrecht.d/67-lindelaan-case-grants.json` (a `grants` row, openregister example-set-access-links-and-grants), test `tests/Unit/Settings/ZuiddrechtCaseGrantsTest.php`.
  - Left: the team row. The shipped woo-verzoek case type hands cases to `behandelaars` (`handling.defaultGroup`), and an example set adds no procedure, so naming "Team Woo en informatie" through the case type is a product decision on `handling.teams`, not example data.
  - Done 30 Nov 2026 (decision 14:45Z, option a): `lib/Settings/example-sets/zuiddrecht.d/67-woo-handling-team.json` appends the cast group Woo en informatie (`zuiddrecht-woo-en-informatie`: Pieter Jansen, Thomas Kuiper) to `handling.teams` of woo-verzoek version 2 through an example-set change; the shipped package keeps `behandelaars` only. The case type save re-projects the team rules (CaseTeamAccessListener). Test `tests/Unit/Settings/ZuiddrechtWooHandlingTeamTest.php`. The row reads the cast group's name, 'Woo en informatie · via het zaaktype'; the board's 'Team ' prefix is the one text difference left for the 4.3 pixel diff (the cast lives in OpenRegister).
- [ ] 4.3 Live pass against the board DqCaseParties with a pixel diff of the Toegang card
  - Live pass 29 Nov 2026 (sandbox NC 34.0.6, PostgreSQL 16, OpenRegister main 232b9774, dossiq development f99de0da) on a Toezichtzaak Bouw case without example grants: red, not ticked. The card reads "5 rechthebbenden" and lists `dossiq-medewerkers` twice and `admin` twice ("eigenaar van de zaak" and "via een regel op alle zaken"), and shows the app principal `app:portaliq` as a grantee. Cause: OpenRegister's grants endpoint folds rule rows by principal, origin AND level (`GrantRowSet::keyOf`), so a group granted on the register and on the case schema answers two rows (`rule:register:group:dossiq-medewerkers`, `rule:schema:group:dossiq-medewerkers`), and the card draws one line per row; the board draws one line per principal. Ways out: OpenRegister folds rule rows per principal and origin as its spec sentence "one row per principal and origin" reads (carrying the widest level), or the record list gets a dedupe key in nextcloud-vue; plus `app:` principals join the card's `hideWhen` list. The pixel diff waits on 4.2's Lindelaan grants (team row is a product decision) and on this.
  - Live rerun 30 Nov 2026 (sandbox NC 34.0.6, PostgreSQL 16, OpenRegister main b0c328ad with #11451 and #11457, dossiq development 2a79ddda, `menu_structure` simple): green on the rows. On a fresh Toezichtzaak Bouw case `GET .../grants?principalTypes=user,group` answers 4 rows, one per principal and origin (`admin` owner; groups `dossiq-medewerkers`, `admin` and `dossiq-background-service` by rule), and drops the `app:portaliq` row (typed `app` now). The card draws 3: `admin` "owner of the case", `dossiq-medewerkers` and the `admin` group "via a rule on all cases"; the service account hidden, then "No links on this case yet". No code change in dossiq was needed. Note for a rerun: `tests/e2e/ci-seed.sh` sets `menu_structure` to `full`, where the Parties tab is the old people panel and neither grants card exists; the card is in the simple profile only.
  - e2e `tests/e2e/case-access-card.spec.ts` (switches to the simple profile and back): one row per principal and origin before the links, no service account or app; the 403 refusal text; the 500 error text, never an empty list. 3 passed against the instance above.
  - Still open: the pixel diff against DqZaakBetrokkenen, which draws the Lindelaan case's team row (4.2, a product decision).
  - Live pass 30 Nov 2026 (sandbox NC 34, MariaDB, php -S, OpenRegister main dbab0d46 with openregister#11451 and #11457, dossiq development 2a79ddda, Zuiddrecht example set incl. 4.2's share, admin in nl, simple structure) on "Openbare verlichting fietspad Lindelaan", Acties > Partijen: both findings of 29 Nov are gone (one row per holder, no `app:` principal). Fixed here: the rows now say what the holder may do and when a share was made ("Lezen · gedeeld door Pieter Jansen op 19 nov", "Lezen en wijzigen · via het zaaktype"), and the pill reads "Tot 14 dec" for a share with an end date and "Vast" otherwise, as DqCaseParties draws them (design D-2/D-3 amended). compdiff DqCaseParties, card Toegang: padding, border, radius, header type equal; still flagged: the header font (sandbox, no Fira Sans), the width (-16 px, column), and the structure: the board draws the "Stand op" history line under the header (`case-grants-history-and-scope`, not this change) and two grant rows where this instance shows five (the install's own rules: owner, `dossiq-medewerkers`, `admin`; and `behandelaars` where the board names "Team Woo en informatie", 4.2's product decision). Not ticked until 4.2 is decided.
