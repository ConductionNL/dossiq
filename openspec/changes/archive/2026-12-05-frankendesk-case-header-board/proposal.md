# The La Frankendesk case page header as board DqCase

## Why
compdiff frankendesk 20261205-0835, DqCase (13 high, 9 medium): the board's header reads case-type pill, status,
"2026-0412 · stap 2 van 5 · behandelaar Inês Carvalho", the name, a line about the request, then the transition
buttons and the stepper. Live, the buttons and a pager sit beside the name and the facts row carries pills and a
breadcrumb under it (pageHeader titleY 118 vs 182, "Bewerken" and "Meer" extra).

## What changes
Configuration only: the frankendesk example set's menu overlay gets a `CaseDetail` page entry with the header options
the KvK set already uses (`breadcrumbPlacement: above`, `headerFieldsPlain`, `headerFields` identifier / steps /
handler, `editInMenu`), plus `headerActionsBelow: true` and `headerLine: "{description}"`. No code changes.
