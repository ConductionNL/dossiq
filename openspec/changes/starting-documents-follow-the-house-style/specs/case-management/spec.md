## ADDED Requirements

### Requirement: A starting document can follow the organisation's house style

A document type with a starting file MAY declare what the file carries of its organisation's house style
(`startingFileStyle`: `organisation`, `texts`, `colours` by role, `logo` part). When the app setting
`starting_documents_follow_house_style` is on, a document made from that starting file SHALL carry Nextcloud theming's
name, primary colour and PNG logo in place of the declared ones. What theming leaves unset SHALL stay as the file has
it. With the setting off, or without a declaration, the document SHALL be the shipped file, byte for byte.

#### Scenario: An advice in another organisation's house style

- **GIVEN** the Collegeadvies declares organisation "Gemeente Zuiddrecht", its palette and `word/media/image1.png`
- **AND** the setting is on, theming's name is "Gemeente Baarn", its primary colour #1A7ABF and its logo a PNG
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document names Gemeente Baarn and nowhere Zuiddrecht
- **AND** its declared colours are #1A7ABF and the steps derived from it
- **AND** its header shows the Baarn logo within the old logo's box
- **AND** it carries no preview image of the old style

#### Scenario: The setting is off

- **GIVEN** the setting is not set
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document is the shipped Collegeadvies, byte for byte

#### Scenario: Theming names the file's own organisation

- **GIVEN** the setting is on and theming's name is "Gemeente Zuiddrecht" with no colour and no logo set
- **WHEN** a handler makes a Collegeadvies on a case
- **THEN** the document is the shipped Collegeadvies
