# Tasks: history-note-card

- [x] Historie tab as a stack of the history card and the note card
- [x] vitest
- [x] Note card title and subtitle in `content`, where the self-titled form card reads them (r25b drew both cards bare; nc-vue fix/r25b-timeline-card-chrome)
- [x] Live check on DqZaakHistorie after the library release
  - Live check on DqZaakHistorie after the library release: done 28 Nov 2026 (help-launchpad-1, NC 34 + MariaDB + Redis, OR main, dossiq development, Zuiddrecht set, pieter on 'Openbare verlichting fietspad Lindelaan'). The Historie tab stacks the history card (Notitie toevoegen + Downloaden in its header, filter chips, the unlabelled 'Intern en openbaar' select) over its own 'Notitie toevoegen' card with the board's subtitle; a note added in that card shows in the history above it. Copy deltas fixed in the same PR: card title 'Historie van de zaak', subtitle 'nieuwste bovenaan', tab 'Historie'. 'Ook wie de zaak las' only shows when OpenRegister reports readEventsVisible for the reader (not for pieter here).
