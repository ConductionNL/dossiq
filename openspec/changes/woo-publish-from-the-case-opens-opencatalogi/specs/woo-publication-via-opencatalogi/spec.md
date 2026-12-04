# woo-publication-via-opencatalogi Delta: woo-publish-from-the-case-opens-opencatalogi

## ADDED Requirements

### Requirement: Publishing a Woo request opens opencatalogi's publish screen

When opencatalogi is enabled, the Publish (Woo) action on a Woo request SHALL open opencatalogi's publish screen for
that case instead of publishing on a confirm. Without opencatalogi the action SHALL keep publishing on a confirm.

#### Scenario: A coordinator publishes a decided Woo request

- **GIVEN** a Woo request whose decision has set the publication status to ready, and opencatalogi enabled
- **WHEN** the coordinator chooses Publish (Woo) under More
- **THEN** opencatalogi's publish screen opens with the case's decision and public documents listed
