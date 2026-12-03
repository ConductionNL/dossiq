---
kind: code
---

# The status dialog shows what changes

## Why
Board DqCasesBulkAction opens the bulk status dialog with a table of what changes per case. The dialog asked for a status and a reason first, and offered the transitions of the first case only.

## What changes
- The picker offers the transitions every selected case offers.
- The dialog lists each selected case: now, becomes, term.
- The act stays two steps (Ruben, 6 Nov): the primary button rehearses, the rehearsal is shown, and the reader confirms in the progress panel. Nothing commits without that confirmation.
- A job that changed every case ends on a result panel naming each case.
- Suspend, resume and extend keep their rehearse step.
