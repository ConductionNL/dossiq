## ADDED Requirements

### Requirement: An administrator keeps the advisory bodies on the Advanced tab

The Advanced tab of dossiq's admin settings SHALL carry the card 'Advisory bodies' between 'Mandate matrix:
administration' and 'Archiving', as board DqAdminAdvanced draws it. The card SHALL list every `advisoryBody` object of
the dossiq register, active or not, five at a time, with Name, Kind, Contact group, E-mail address and Specialisations,
an empty cell read as a dash, and SHALL say under the table how many of how many it shows. A search on name or
specialisation SHALL put the bodies whose specialisation matches first, then those whose name matches, and SHALL leave
no body out. 'Add advisory body' and 'Edit' SHALL open one form that saves the object in OpenRegister; a body without a
name, or with an e-mail address that is not one, SHALL NOT be saved, and a refusal from OpenRegister SHALL be shown in
the form.

#### Scenario: A search on a specialisation brings its bodies up

- **GIVEN** 15 advisory bodies, three of which carry the specialisation 'brandveiligheid'
- **WHEN** the administrator searches 'brand'
- **THEN** those three are the first rows, and the card says the three are on top and all 15 stay to choose

#### Scenario: An administrator adds an outside body

- **GIVEN** the Advanced tab
- **WHEN** the administrator chooses 'Add advisory body', names it, leaves the kind on external organisation, gives an
  e-mail address and the specialisations 'milieu, bodem', and saves
- **THEN** an `advisoryBody` object is created with type `external`, the address and the specialisations `milieu` and
  `bodem`, and the card lists it

#### Scenario: A body without a name is not saved

- **WHEN** the form's name is empty
- **THEN** Save is not available and the form says the body needs a name
