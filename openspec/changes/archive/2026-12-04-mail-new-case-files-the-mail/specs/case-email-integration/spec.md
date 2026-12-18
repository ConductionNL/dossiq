## ADDED Requirements

### Requirement: A case made from a mail keeps the mail and its attachments

When dossiq's New case dialog, opened from a mail through OpenRegister's Mail panel, creates a case, dossiq SHALL file that mail on the new case before it hands the case back to the panel: the message as an `.eml` file named after its subject, and every attachment under its own file name. The files SHALL be stored through OpenRegister's file upload for the case object, so they are the case's documents. Dossiq SHALL read the mail through Nextcloud Mail's own API as the signed-in user.

#### Scenario: The mail and its attachment land on the new case
- **GIVEN** a mail in Nextcloud Mail with subject "Aanvraag kapvergunning" and one attachment `situatie.pdf`
- **WHEN** the person presses "+ New case from this mail" in OpenRegister's panel and saves dossiq's dialog
- **THEN** the case MUST be created
- **AND** the case's documents MUST hold `Aanvraag kapvergunning.eml` and `situatie.pdf`
- **AND** the panel MUST connect the mail to the case as before

#### Scenario: A mail without subject
- **GIVEN** a mail without subject
- **WHEN** a case is created from it
- **THEN** the mail MUST be filed as `mail-<id>.eml`

#### Scenario: Filing fails
- **GIVEN** the mail cannot be read or the upload is refused
- **WHEN** the case is created from the mail
- **THEN** the case MUST stay created and be handed to the panel
- **AND** the person MUST be told that the mail and its attachments could not be saved on the case

#### Scenario: The dialog is closed without a case
- **GIVEN** dossiq's dialog opened from a mail
- **WHEN** the person closes it without saving
- **THEN** nothing MUST be filed
