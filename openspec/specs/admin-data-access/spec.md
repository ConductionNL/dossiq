# admin-data-access Specification

## Purpose
What dossiq does for admin data access. The requirements were first written by the changes `admin-data-access` (archived 2026-11-30 under `openspec/changes/archive/2026-11-30-admin-data-access/`) and `privacy-and-social-domain-groups` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-privacy-and-social-domain-groups/`) and cover: The records behind admin-only pages MUST carry their own authorization; Privacy officers MUST read and handle data breaches; Social-domain staff MUST own the social-domain records; The role groups MUST be provisioned.

## Requirements

### Requirement: The records behind admin-only pages MUST carry their own authorization

avgIncident, supplierUser, tenantUser, tenantMandate and tenantBillingEvent SHALL each declare a schema-level authorization block, so the register block that grants every member of staff does not reach them. No verb SHALL be granted to `public` or `authenticated`, and update and delete SHALL be limited to admin and beheerders, with the background service account where a job writes and the role group that owns the record (`dossiq-privacy` for avgIncident, below).

#### Scenario: A member of staff reads supplier accounts

- **GIVEN** a user in `dossiq-medewerkers` who is not in `admin` or `beheerders`
- **WHEN** they request the supplierUser objects from OpenRegister
- **THEN** OpenRegister refuses the read

#### Scenario: A member of staff reports a data breach

- **GIVEN** a user in `dossiq-medewerkers`
- **WHEN** they create an avgIncident
- **THEN** OpenRegister accepts it
- **AND** that user cannot read the list of breaches

#### Scenario: The mandate check reads as the signed-in user

- **GIVEN** a member of staff working in a tenant
- **WHEN** MandateValidationMiddleware reads their tenantUser and tenantMandate rows
- **THEN** the read is allowed
- **AND** the same user cannot change those rows

### Requirement: Privacy officers MUST read and handle data breaches

A user in `dossiq-privacy` SHALL be able to read and update avgIncident objects. Admin and beheerders keep that access. Every member of staff SHALL still be able to create one. The data breach register and the Privacy page's Data breaches tab SHALL be offered only to users holding the `privacy` role permission.

#### Scenario: A privacy officer opens the Privacy page

- **GIVEN** a user in `dossiq-privacy`
- **WHEN** they open Privacy
- **THEN** the Data breaches tab shows, and the register lists the breaches

#### Scenario: A member of staff opens the Privacy page

- **GIVEN** a user in `dossiq-medewerkers` only
- **WHEN** they open Privacy
- **THEN** the Data breaches tab does not show
- **AND** OpenRegister refuses their read of avgIncident

### Requirement: Social-domain staff MUST own the social-domain records

A user in `dossiq-sociaal-domein` SHALL be able to read, create and update indicatiestelling, mdoOverleg and reIntegratieTraject objects. Admin and beheerders keep that access, and the background service account keeps its access. Other staff SHALL NOT read or write them. The Indications, Case meetings and Re-integration trajectories pages SHALL be offered only to users holding the `sociaal-domein` role permission.

#### Scenario: A member of staff outside the group reads an indication

- **GIVEN** a user in `dossiq-medewerkers` only
- **WHEN** they request indicatiestelling objects
- **THEN** OpenRegister returns none

### Requirement: The role groups MUST be provisioned

`dossiq-privacy` and `dossiq-sociaal-domein` SHALL be created by the repair step that creates dossiq's other groups, so the authorization names groups the server has.

#### Scenario: Install

- **WHEN** dossiq's repair steps run on an instance without the groups
- **THEN** both groups exist, seeded with the administrators

### Requirement: The data breach register shows the board's columns (REQ-DLK-001)

The data breach register SHALL list each breach with its number, the date it happened, what happened, how many people
it concerns and its status, and SHALL open a breach from its row. The number SHALL be issued by the system as
DL-<year>-<sequence> from the register's own counter, never repeated. The status SHALL be one of being assessed,
closed without a notification, or reported to the Autoriteit Persoonsgegevens, and a new breach SHALL start as being
assessed. The register SHALL offer to report a breach and to export the listed breaches. The register SHALL stay on the
in-app page offered to holders of the privacy permission; the admin settings SHALL only link to it.

#### Scenario: a privacy officer records a breach

- **GIVEN** a user with the privacy permission on the data breach register
- **WHEN** they report a breach with its date, what happened and 12 people affected
- **THEN** the breach is listed with a number like DL-2026-001, the count 12 and the status being assessed

#### Scenario: an export for the AP

- **GIVEN** the register filtered to this year
- **WHEN** the privacy officer exports it
- **THEN** a CSV or Excel file of the listed breaches is downloaded

#### Scenario: the admin settings link to the register

- **GIVEN** an administrator on the Advanced tab of the admin settings
- **WHEN** they look for the data breaches
- **THEN** they find a link to the register and no breach data on the settings page
