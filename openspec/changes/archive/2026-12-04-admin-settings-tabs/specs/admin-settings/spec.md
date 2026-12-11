# admin-settings Delta: admin-settings-tabs

## ADDED Requirements

### Requirement: The admin page keeps the open tab in the address fragment

The admin settings page SHALL keep the open tab in the address fragment (`#<tab id>`), follow the fragment when it changes, and fall back to the last tab opened in this browser when the fragment names no tab. An address that names the tab in the query (`?tab=<id>`, optionally followed by `#section-<x>`) SHALL still open that tab and bring the named section into view.

#### Scenario: A link to a tab
- GIVEN an administrator opening `/settings/admin/dossiq#system`
- THEN the System tab is open
- WHEN they open the Mail tab
- THEN the address reads `#mail`, as a new history entry
- WHEN they go Back
- THEN the address reads `#system` and the System tab is open again

#### Scenario: An old address
- GIVEN an administrator opening `/settings/admin/dossiq?tab=advanced#section-term-definitions-all`
- THEN the address becomes `/settings/admin/dossiq#advanced`, the Advanced tab is open and the term definitions card is scrolled into view

### Requirement: The admin page is one delegated settings panel

dossiq SHALL register one admin settings panel. Its delegation SHALL hand a delegated administrator the configuration keys of the Mail tab's shared mailbox settings.

#### Scenario: Delegating the mailbox
- GIVEN the admin settings panel
- THEN `getAuthorizedAppConfig()` lists `email_mail_account_id` and `email_imap_folder` for dossiq
- AND `appinfo/info.xml` registers no second `<admin>` panel
