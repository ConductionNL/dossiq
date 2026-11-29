# Design: brc-writes-new-besluiten-to-decidiq

Status: open on one question (below). Written by the dossiq builder on
29 Nov 2026 after reading both sides of the seam; no code is built yet.

## What the code does today

- `BrcController::create('besluiten')` calls `ZgwService::handleCreate()`,
  which maps the ZGW body inbound with the `zgw_mapping_decision` app-config
  mapping and saves it with OpenRegister into `sourceRegister`/`sourceSchema`
  of that mapping. The mapping is seeded by `LoadDefaultZgwMappings` from
  `DocumentResourceMappings::DECISION`, with the schema taken from
  `decision_schema` (REQ-BRC-020 makes that resolve to decidiq's schema id when
  the key is empty). The register stays dossiq's.
- The mapping projects dossiq's field names: `title`, `explanation`, `case`,
  `decisionType` (the besluittype UUID), `responsibleOrganisation`,
  `governingBody`, `decisionDate`, `effectiveDate`, `expiryDate`,
  `publicationDate`, `deliveryDate`.
- `ContractDecisionDelegationService::raiseDecision()` dispatches
  `DecisionRequestedEvent`. decidiq's `DecisionRequestedListener` forwards only
  the provenance block, `title`, `text`, `decisionDate`, `outcome` and
  `context`. `DecisionIntegrationService::createDecision()` then refuses any
  `decisionType` outside the configured vocabulary (`decision_types`), writes
  `lifecycle: draft` and defaults `outcome` to `adopted`.
- `occ dossiq:migrate-besluiten` (`BesluitMigrationService`) writes straight
  into decidiq's schema with OpenRegister, not through the seam. Its
  `FIELD_MAP` maps `decisionType` to `decisionType`, `description` to `text`,
  `explanation` to `background`, and sends `case` through the subject block.

## Gaps the proposal did not name

1. **The seam drops the besluit.** Every BRC field except `title` and
   `decisionDate` is lost in `DecisionRequestedListener::buildDecisionData()`.
   Task 1.1 needs decidiq to forward a besluit record block and write it.
2. **The besluittype does not fit `decisionType`.** A ZGW besluit's
   `besluittype` is a UUID of a ZTC besluittype. decidiq's `decisionType` is a
   vocabulary slug validated on create, so every BRC POST through the seam
   would be refused (fail closed: every create answers an error). The migration
   avoids this only because it bypasses the seam, and so it already writes
   UUIDs into a field decidiq documents as a slug.
3. **Lifecycle.** A ZGW besluit is a decision already taken. createDecision
   writes `draft`, so a BRC-created besluit would show in decidiq as an open
   draft.
4. **Two projections.** A decidiq row uses `text`, `background` and the subject
   block where the dossiq mapping uses `description`, `explanation` and `case`.
   Reading both stores (tasks 2.1, 2.2) needs a second inbound/outbound
   mapping for decidiq rows, the same projection as the migration's
   `FIELD_MAP`, so the ZGW answer is identical whichever store holds the row.

## The open question (queued for Ruben in COORDINATOR-QUEUE.md)

Where does a ZGW besluittype live on decidiq's Decision?

- (a) decidiq adds one vocabulary entry for a ZGW besluit (for example
  `zgw-besluit`, seeded with the existing repair step) and one property
  `besluittype` (the ZTC reference). The listener forwards a `record` block
  with the BRC fields, the service writes them and sets the lifecycle of a
  taken decision. The migration is corrected to the same shape. Keeps the seam
  and decidiq's vocabulary rule. Recommended.
- (b) Drop the seam from REQ-BRC-022: dossiq writes the besluit straight into
  decidiq's schema with OpenRegister, as the migration does, keeping the
  besluittype UUID in `decisionType`. Smallest build, but no mandate check and
  decidiq's vocabulary rule stays broken for these rows.
- (c) decidiq's vocabulary check accepts a UUID-shaped `decisionType` from
  sourceApp `procest`. Small, but turns the vocabulary into a convention.

## Once decided

Build order: decidiq first (listener record block, service write, vocabulary
seed, tests), then dossiq task 1 (create through the seam, read the created row
back and answer it outbound with the decidiq projection), then task 2 (lookup
order decidiq then local, index merge with `externalReference` `dossiq:<uuid>`
deduplication).
