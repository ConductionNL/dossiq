# New case deep link

## Problem
The Launchpad Vandaag board's "Issue melden" needs a link that opens dossiq's New case dialog. Pipelinq uses `?new=1` for the same job.

## Change
`/cases?new=1` is turned by a router guard into the library index page's own `?action=create`, which opens the existing dialog and removes the parameter. Other query parameters stay. When the link names `caseTypeIdentifier`, the guard looks up the offered case type version and passes its uuid as `caseType`, which the index page seeds through `createQueryFields` (REQ-FCF-014).

## Not in this change
A create-rights check has no client source (OpenRegister refuses at save). It is a follow-up story; the scenario "no rights to create" is not part of this change.
