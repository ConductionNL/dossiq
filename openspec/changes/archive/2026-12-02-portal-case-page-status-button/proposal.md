# Proposal: portal-case-page-status-button

## Why

portaliq's case page (`case-page-tasks-decision-dates-and-next-step` T08) still
differs from board Zaak after portal-case-page-next-step: no case type declares
`portalStatusActions`, so no button shows at the current step; the banner names
no day, because `vragenAanU` names no `dueField`; and the page's tasks block
stands above the steps, where the board draws "Uw taken bij deze zaak" below
them.

A shipped case type or an example set cannot key `portalStatusActions` by the
status uuid the portal reads: those uuids are made when the statuses are
imported. So the declaration could not be written at all.

## What changes

- A case type may key `portalStatusActions` by a status's role
  (`in-progress`) or name (`In behandeling`). On every save of the case type
  dossiq adds the same entry under the uuid of the status the key names. The
  key as written stays, so a declaration reads back as it was written.
- `vragenAanU` projects the request's `kind` (`aanvulling` or
  `verduidelijking`), the task type a `task` button names as its target, and
  declares `dueField: hersteltermijn`.
- The case page reads: outcome or banner, steps, then "Uw taken bij deze zaak"
  (the requests on this case), Gegevens, Stukken, the timeline, the call to
  write and the case actions.
- The Zuiddrecht example set gives the omgevingsvergunning the button
  "Stuur de ontbrekende stukken" at its in-progress status, opening the first
  open request for completion on the case. The shipped case type is unchanged.

## Out of scope

- The planned decision date of the example case "Dakkapel Lindelaan 14": the
  case lives in portaliq's part of the Zuiddrecht set, so its
  `plannedEndDate` is added there.
- Drawing the button on a case page that splits the case into blocks: that is
  portaliq's case screen.
