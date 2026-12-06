# Proposal: company-record-last-changed

## Why

Board kvk/PtCompany opens the company page with "Handelsregister · bijgewerkt vandaag, 09.14 uur": when the register last changed the entry. The company record has no such fact, and the object's own write time is when the copy was stored, not when the register changed it (and a portal reading a magic-table row does not reliably get it). Live draws no line, so the title sits 27px high (compdiff kvk 20261206-1224).

## What changes

- kvkCompany 1.10.0 declares `lastChangedAt` (date-time): when the register last changed the entry.

## Impact

Configuration only (register.d/25-brp-kvk.json). The kvk seed fills it; portaliq's mijn-kvk reads it for the meta line.
