# Design

Every appointment belongs to one calendar owner, and each owner's agenda is drawn on its own boards: Sanne's on
kvk/Dashboard and kvk/LpStart, Ruud's on kvk/LpTeamLead. So a board's second part can be written into that owner's
appointment without changing another board.

Sanne's other three appointments stay as they are: kvk/Dashboard and kvk/LpStart print them differently ("balie 2" vs
"balie 2 · inschrijving eenmanszaak", "telefonisch" vs "telefonisch · starter, wil zzp'er worden", "online" vs
"online · Iris Brouwer"; Dashboard also writes the titles in lower case with the case after a comma). One appointment
cannot match both boards; the short form already matches kvk/Dashboard's place and kvk/LpStart's title. Making the two
boards agree is a board question, not seed data.

Some of Ruud's lines are not places ("met facilitair"). The card prints `location` and nothing else, and these
appointments exist only for the demo, so the boards' line is written there.
