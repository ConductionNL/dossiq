## MODIFIED Requirements

### Requirement: A citizen opens and cancels an appointment from a public link
The public appointment link MUST open a manifest page, not a hand-written view.

#### Scenario: The public page is declared as a public detail page
- **GIVEN** the page `PublicAppointment` on `/public/appointments/:id`
- **WHEN** the manifest is read
- **THEN** it is a `detail` page with `public: true` that reads the token endpoint, and no `type: "custom"` entry or `PublicAppointmentPage` remains

#### Scenario: Cancel is offered only while scheduled
- **GIVEN** an appointment whose status is `scheduled`
- **WHEN** the page loads
- **THEN** a confirmed Cancel action posts to the token's cancel endpoint
- **AND** the action is not offered for any other status

#### Scenario: An unknown token shows the not-found state
- **GIVEN** a token that does not resolve
- **WHEN** the page loads
- **THEN** the shared not-found state renders
