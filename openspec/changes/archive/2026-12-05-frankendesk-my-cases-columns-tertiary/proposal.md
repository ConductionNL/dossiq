# La Frankendesk My cases draws Kolommen and Exporteren as text buttons

## Why
Board frankendesk/DqCases draws Kolommen, Exporteren and Nieuwe zaak beside the title; Kolommen and Exporteren are
text buttons in the link colour. Measured on 5 Dec (report frankendesk/20261205-0437) the live page draws no
Kolommen and an outlined Exporteren.

## What changes
The frankendesk example set's `my-caseload` view overrides `headerButtons` with the generic options nextcloud-vue#2819
added: a `columns` button (the column chooser beside the title) as `tertiary` with the FilterVariant icon, and the
export button as `tertiary`. Configuration only: every other set and the page's own config are unchanged. Needs
`@conduction/nextcloud-vue` with #2819 (the `dev` channel); without it the columns entry is not drawn and the export
button stays secondary.
