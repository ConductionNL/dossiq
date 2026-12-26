# The La Frankendesk case list as board DqCases draws it

## Why
Board frankendesk/DqCases (design-system main, screens-src/frankendesk) shows Inês's own cases: tabs Open,
Wacht op organisatie, Afgerond and Alles with counts, the columns Zaak (case type with the number under it),
Organisatie, Stap, Status, Termijn and Behandelaar, the eyebrow "Dossiq · Gedeelde werkplekken" and the line
"5 open zaken, 1 met een termijn vandaag, 1 wacht op de organisatie." Live, "Mijn zaken" opened My work instead,
with the generic case list columns.

## What changes
Configuration only, in Dossiq's part of the frankendesk example set (`appConfig` `menu_overlay`, the same
mechanism the kvk set uses for its werkvoorraad):
- the menu the frankendesk seed wrote before, except that My cases opens the case list on the saved view
  `my-caseload` (assignee is the reader);
- that view's overrides: title, breadcrumb and meta, count line (`countText` + `countValues`), search placeholder,
  the board's six columns and four counted tabs.
- four English source strings with Dutch translations in the catalogues.

No PHP or Vue code changes; nothing is named after La Frankendesk outside the example set.
