# woo-publication-via-opencatalogi Delta: woo-publish-from-the-case-opens-opencatalogi

## ADDED Requirements

### Requirement: The case links out to the publication on opencatalogi's publication page

After a Woo decision is published from the case, the link the case carries to the publication (`wooPublicationUrl`,
shown as "Published: view the publication") SHALL open opencatalogi's publication page for that publication,
`/index.php/apps/opencatalogi/publications/<catalogSlug>/<publicationId>`. The same path SHALL be used wherever
dossiq links a case to an opencatalogi publication. Publishing itself SHALL stay on the case, behind the publish
dialog's confirm (board opencatalogi/OcPublish).

#### Scenario: The handler opens the publication after publishing

- **GIVEN** a Woo request whose decision is ready to publish, handled by the current user, and opencatalogi enabled
- **WHEN** the handler chooses Publish (Woo) under More and confirms
- **THEN** the case shows "Published: view the publication"
- **AND** that link opens opencatalogi's publication page with the published decision

#### Scenario: The link names opencatalogi's page route

- **GIVEN** the publication catalogue slug `publication` and a publication `pub-1`
- **WHEN** dossiq writes the publication link on the case
- **THEN** the path is `/index.php/apps/opencatalogi/publications/publication/pub-1`

### Requirement: The publication names the organisation that owns the case

The publication dossiq writes for a Woo decision SHALL carry `organization`, the OpenRegister organisation that owns
the case, so opencatalogi accepts it as published and derives its DiWoo publisher from it.

#### Scenario: A Zuiddrecht case publishes as Gemeente Zuiddrecht

- **GIVEN** a Woo request owned by the organisation Gemeente Zuiddrecht
- **WHEN** its decision is published from the case
- **THEN** the publication's `organization` is Gemeente Zuiddrecht's uuid
- **AND** opencatalogi accepts the publication
