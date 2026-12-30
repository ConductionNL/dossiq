# personal-settings-surface Specification

## Purpose
The personal settings page and the other settings bundles render outside the app page. This capability makes sure the library components on those pages look the same as inside the app, so a user reads the same layout everywhere.

## Requirements

### Requirement: Settings bundles that use the library load its stylesheet

Every webpack entry that imports `@conduction/nextcloud-vue` SHALL import
`@conduction/nextcloud-vue/css/index.css`, so library components render with
their own styles outside the app page too.

#### Scenario: The notification table on Settings > Personal > Dossiq
@e2e exclude covered in part by tests/vitest/notificationsReadsMeldingen.spec.js::reads Meldingen in Dutch and tests/vitest/notificationEmailOptIn.spec.js::draws one column per declared channel, named as the board does (the section reads "Meldingen" and the table has the columns "In Nextcloud" and "Per e-mail") (vitest); the disclosure "Bundeling en testbericht" and the scope picker's full label are not asserted, as nothing renders the page in a test

- **GIVEN** a person on Settings > Personal > Dossiq
- **WHEN** the "Which notices reach me" table renders
- **THEN** the section "Meldingen" (en "Notifications") shows the table with the columns "In Nextcloud" and "Per e-mail"
- **AND** the bundling choice sits behind the disclosure "Bundeling en testbericht", as board DqPersonalSettings draws it
- **AND** the scope picker shows its whole label and value

### Requirement: The personal settings open with the views in my menu

The user settings dialog SHALL draw the library's Views in my menu section (`views`) first, before dossiq's own
sections, where the case type picker was.

#### Scenario: DqPersonalSettings

- **GIVEN** a user opens Persoonlijke instellingen
- **THEN** the first section is "Weergaven in mijn menu", listing their pinned views with "Uit menu halen" and a
  "Weergave toevoegen" picker

### Requirement: Self-service substitution is a personal setting

A user's own substitution (vervanging) registration SHALL be presented as a
Nextcloud **personal** setting, registered via `<personal>` in
`appinfo/info.xml`, and SHALL NOT be a top-level app page or navigation entry.
The surface SHALL remain scoped to the authenticated user, with that scoping
enforced server-side.

#### Scenario: Substitution appears under personal settings

- **GIVEN** a user opens Settings → Personal
- **THEN** a procest substitution section is available
- **AND** it lists only substitutions where that user is the absentee

#### Scenario: The standalone substitution page is gone
@e2e exclude covered by tests/Unit/Architecture/RetiredPagesStayGoneTest.php::testTheStandaloneSubstitutionPageIsGone (phpunit)

- **GIVEN** the manifest
- **THEN** no `/substitution` page and no substitution menu entry exist

### Requirement: The coordinator substitution console stays an app page

The coordinator-facing substitution console — register-on-behalf, revoke,
inspect capacity-stamped actions, bulk reassignment — SHALL remain an app page,
because it operates on other users' records and is not a personal setting. Its
coordinator-role check SHALL remain enforced server-side.

Since 20 October 2026 its one home is the Substitution tab of the admin settings,
and the old `/substitution-admin` address redirects there.

#### Scenario: The admin console is unaffected
@e2e exclude covered by tests/vitest/substitutionAdminAddress.spec.js::sends the old address to the Substitution tab of the admin settings and has no page or menu entry of its own any more (vitest), and tests/Unit/Controller/SubstitutionControllerContractTest.php::testBothReadEndpointsRefuseASessionLessCallerWith403 and testActionsRefusesAnUnrelatedCallerBeforeReadingTheAuditTrail (phpunit)

- **GIVEN** the manifest
- **THEN** the app declares no `/substitution-admin` page and no menu entry for it, and a bookmark to `/substitution-admin` sends the browser to the Substitution tab of the admin settings (Ruben, 20 October 2026)
- **AND** a non-coordinator calling its endpoints is refused server-side
