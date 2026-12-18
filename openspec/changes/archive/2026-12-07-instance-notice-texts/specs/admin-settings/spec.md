## ADDED Requirements

### Requirement: An administrator edits the text of each resident notice (REQ-NTX-001)

The General tab of the admin settings SHALL show a card with one row per resident notice: the acknowledgement of
receipt, the status change, the reminder for missing information and the decision. Each row SHALL show the notice,
its subject, its text and the channels it goes out through. Editing a row SHALL open an inline editor with the subject,
the text and the keys the text may use, each named in words. Saving SHALL store the instance-wide wording that the next
notice of that kind uses. Restoring SHALL put the standard wording back. A preview SHALL show the text filled in for a
case number the administrator gives. Only an administrator SHALL read or change these texts.

#### Scenario: an administrator changes the status-change text

- **GIVEN** an administrator on the General tab
- **WHEN** they edit the status-change row, change its subject and save
- **THEN** the row shows the new subject
- **AND** the next instance-text status-change notice uses it

#### Scenario: restoring the standard text

- **GIVEN** a notice whose text was changed
- **WHEN** the administrator restores the standard text
- **THEN** the row shows the shipped wording again

#### Scenario: a preview with a case

- **GIVEN** the editor of a row is open
- **WHEN** the administrator previews it with case number 2026-0110
- **THEN** the subject and text show 2026-0110 where `{reference}` stands

#### Scenario: a non-administrator

- **WHEN** a user who is not an administrator asks for the texts
- **THEN** the request is refused
