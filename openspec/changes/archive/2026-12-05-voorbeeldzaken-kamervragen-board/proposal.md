# The Kamervragen list of the voorbeeldzaken example set follows its board

## Why
Board `rijkshuisstijl/DqKamervragen` draws the ministry's Kamervragen list: the title Kamervragen with
a line on the three-week term, Exporteren and Kamervragen registreren, four figures (open, termijn
binnen 5 dagen, uitstelbericht verstuurd, op tijd beantwoord), tabs Open, Termijn deze week, Uitstel
gevraagd and Beantwoord, filter selects, and the columns Nummer, Onderwerp, Ontvangen, Termijn, Stap
and Behandelaar. The saved view `parliamentary-questions` (change voorbeeldzaken-navigation) only set
its title, so the page drew the generic case list (Alle zaken columns, Type and Team, chips, bulk band).

## What changes
- `lib/Settings/example-sets/voorbeeldzaken.json`: the `parliamentary-questions` default view carries
  page `overrides` (nextcloud-vue saved-view overrides, the mechanism the frankendesk set's
  `my-caseload` view uses): count line, header buttons, stat row, tabbed quick filters, a Stap filter
  select, the board's columns, a footer note, table only, no sidebar.
- No code changes. Every key is a generic CnIndexPage config key.
