# Design

- Sections, not a new widget: `overviewSections` rows read the case's properties by name, with labels
  in Dutch and English. The board's quote block is one row in a one-column section; the six facts
  are a three-column section; the core is a one-column section of three numbered rows.
- `overviewCards` lists only `case-overview-sections`. Per `register.d/99-case-type-overview-cards.json`,
  the generic cards show only while that list is empty, so the note loses them without a page change.
- Datum reads the case's `receivedAt`, so it moves with the seed's date offsets.

## Decisions to confirm
- The board's Parafen route, Documenten list, Termijn anchor, Gekoppeld, Taken and Verloop side
  cards are not in this change; they follow per card.

## Paraaf buttons (task 4)
The board's three header buttons are the case type's own transition buttons (case-type-transition-actions).
`label` is a plain string and the beleidsnota package is also used in English (La Frankendesk's
hot-desking policy), so `transitionActions` becomes translatable in the caseType schema: OpenRegister's
TranslationHandler resolves a language-keyed value of any type, so `{ "nl": [...], "en": [...] }` hands
each reader one list, and a plain list (the KvK packages) is not language-keyed and stays as it is.
Paraaf zetten and Paraaf met opmerking move the note to Vastgesteld (the decision); the per-signatory
parafen route has no status of its own in this package. request-information stays in headerActions so
La Frankendesk keeps its button.

## Documenten (task 5b)
The board's Documenten card lists the note's documents. It is a generic Overview card, `case-documents-list`, that any
case type lists in `overviewCards`; its rows come from `GET /api/cases/{id}/dossier` (`informatieobjecten`), the
listing the Files tab reads, so it shows a reader exactly the documents that tab shows them. Title is the file name,
the meta line the creation date, the sender and the document's description (the board's "bijlage 1", "6 pagina's"),
and the chip is the document type. "Document toevoegen" opens the Files tab (`open-tab`), where a document is uploaded
with its metadata; the card has no upload of its own, so there is one way to add a document. The board's "Office"
prefix and per-type chip colours are not drawn: the listing does not say which editor holds a file, and a generic card
does not know which type names deserve the accent.

## Parafen (task 5c)
The per-signatory route is not dossiq's record: decidiq owns sign-off routes (besluitvorming-leaf: dossiq reads,
decidiq decides). An `ApprovalRoute` declares the steps, its `DecisionStage` rows are the route in flight for one
subject (here the case uuid), and `ApprovalAction` rows are what each signer did, append-only. The card reads the
stages through decidiq's `ApprovalRouteService::stagesFor` (its one reader of stage rows) and the actions through
OpenRegister, so nothing is copied onto the case and the card cannot disagree with decidiq's page. A step reads
submitted (a preparatory step), approved, approved with a remark (its action carries a comment), sent back, skipped,
your turn (the open step is assigned to the reader), waiting, or not yet. The signer is the actor of the step's last
action, else the stage's assigned person; a role step without a person shows its label as the name.
Not drawn: the board's remark as a tinted block (the card's muted `text` line carries it), the route's provenance
("route uit het zaaktype Nota"), and the per-step progress strip under the title. The paraaf buttons still move the
note to Vastgesteld; recording a paraaf as a decidiq action from those buttons is a follow-up.
