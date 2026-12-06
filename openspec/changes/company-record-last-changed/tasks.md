# Tasks: company-record-last-changed

- [x] **T01**: kvkCompany 1.10.0 declares lastChangedAt (date-time); JSON parses
- [ ] **T02**: kvk seed fills it; measured on kvk-PtCompany (meta line, title y 242)
  - 6 Dec 2026 (live-5): the seed writes `lastChangedAt` `{{datetime:0 09:14}}` on Gouden Korst; live it reads back 2026-12-06T08:14:00+00:00 (09:14 Amsterdam, the board's 'bijgewerkt vandaag, 09.14 uur'). Left: the meta line measured on PtCompany, which portaliq draws.
