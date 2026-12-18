## ADDED Requirements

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
