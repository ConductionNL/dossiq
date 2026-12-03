# Design

A case's deadline is its startDate plus the case type's processing period (UBO-opgave: P2W); the paused term does
not move it. So the start moves, never the deadline. The term keeps the set's rule that a waiting case's paused term
starts with its case and ends after its case type's period (KvkWaitingTermsPausedTest).

Considered: making another of Iris's cases late. Her other five fall due on days 4 to 12; moving one of those (other
than HR-2026-0399) before day 0 adds a seventh case to "termijnen deze week" (deadline <= today + 7) and pushes a
board row out of "Termijnen in gevaar" (limit 6). HR-2026-0399 itself is drawn on the board with a date in the coming
days ("4 december"). HR-2026-0410 is the case the board draws without a date (its clock is paused).

Known difference that stays: sorted by deadline, HR-2026-0410 is now the second row of "Termijnen in gevaar"; the
board draws it last, with "klok gepauzeerd, 12 dagen" in the date column. Both are widget configuration of the
team lead page, not data.
