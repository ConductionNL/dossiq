# La Frankendesk My cases draws the board's header buttons

## Why
Board frankendesk/DqCases draws Exporteren and Nieuwe zaak beside the title. Measured on 4 Dec (report
frankendesk/20261204-0957) the live page draws Downloaden, Acties and Nieuwe zaak: the board look's default header.

## What changes
The frankendesk example set's `my-caseload` view overrides `headerButtons` (a nextcloud-vue saved-view override
key): an export button labelled Export with the Upload icon, and the add button as primary. Configuration only: the
page's own config and every other set are unchanged.
