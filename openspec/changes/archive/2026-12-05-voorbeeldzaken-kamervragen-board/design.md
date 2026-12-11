# Design

The view's `overrides` replace page config keys only while the view is active, so Alle zaken and
Nota's are unchanged.

| Board part | Config |
| --- | --- |
| Title and the term line | `title`, `showTitle`, `countText` |
| Exporteren, Kamervragen registreren | `headerButtons` export + add (primary) |
| Four figures | `statRow`, `stat` tiles counting `case` over `caseTypeIdentifier: kamervragen`; termijn binnen 5 dagen = open with `deadline[lt] @today+5d` (error), uitstelbericht verstuurd = open with `extensionCount[gt] 0` (warning), op tijd beantwoord = ratio of answered without an extension over all answered (success) |
| Tabs Open, Termijn deze week, Uitstel gevraagd, Beantwoord | `quickFilters` with `showCount`, `quickFilterStyle: tabs`, `quickFilterPlacement: row` |
| Stap select | `filterSelects` over `status` from the kamervragen status types |
| Columns | `columns`: identifier, title with the requester as second line, receivedAt, deadline (due colouring), status, assignee |
| Footer legend | `footerNote` |

## Decisions to confirm
- "Op tijd beantwoord" is counted as answered without a deadline extension: the case has no field that
  says an answer was sent after its deadline.
- Behandelaar, Dossier, Commissie and Termijn selects are left out: no case field holds the committee or
  the dossier, and a select on `assignee` has no option source. The Status column with the elapsed-term
  bar has no cell widget yet.
