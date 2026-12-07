## ADDED Requirements

### Requirement: The processing register shows the DPO's three rows (REQ-FG-001)

Dossiq SHALL offer the data protection officer an in-app processing overview, limited to dossiq's registers, with three
rows: the processing catalogue (dossiq's activities in OpenRegister's processing register, how many are confirmed and
when one last changed, opening OpenRegister), the unclassified processing (the case types that name no processing
activity, with a way to classify them) and the subject access request per person (the export OpenRegister makes and
logs). The page SHALL be offered only to holders of the `fg` permission: members of OpenRegister's FG group, admins and
beheerders. OpenRegister's default FG group SHALL be provisioned with dossiq's role groups. The admin settings SHALL
only link to the page.

#### Scenario: the DPO reads the overview

- **GIVEN** a member of OpenRegister's FG group, dossiq's seven activities in the register of which two are published, and one case type without a processing activity
- **WHEN** they open the processing register
- **THEN** the catalogue row says 2 of 7 activities confirmed and the unclassified row says 1 to classify

#### Scenario: a privacy officer who is not the DPO

- **GIVEN** a member of dossiq-privacy who is not in OpenRegister's FG group
- **WHEN** they look for the processing register
- **THEN** the menu shows no entry and the page does not open

#### Scenario: the admin settings link to the page

- **GIVEN** an administrator on the Advanced tab of the admin settings
- **WHEN** they look for the processing overview
- **THEN** they find a link to the processing register and no processing data on the settings page
