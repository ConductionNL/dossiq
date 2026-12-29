# New case deep link

## Problem
The Launchpad Vandaag board's "Issue melden" needs a link that opens dossiq's New case dialog. Pipelinq uses `?new=1` for the same job.

## Change
`/cases?new=1` is turned by a router guard into the library index page's own `?action=create`, which opens the existing dialog and removes the parameter. Other query parameters stay.

## Not in this change
The case type preset (`caseTypeIdentifier`) needs the library's create dialog to read seed values from the address. It is a separate story in nextcloud-vue. A create-rights check has no client source (OpenRegister refuses at save).
