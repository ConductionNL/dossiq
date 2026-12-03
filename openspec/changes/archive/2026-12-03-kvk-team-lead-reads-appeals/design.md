# Design

Reading a case is answered by OpenRegister from rows Dossiq projects: the reader's own groups
(AssignedGroupReadRows), case type rights rows, and the handling team rules (one entry per handling team over the
case types it handles). A team lead's sub-team queue is a list filter, not a read grant. The smallest change that
grants exactly the board's story is the handling team, set by the example set on the one case type that lacks it.
A generic "team lead reads the sub-teams it leads" grant was considered; it would widen reading for every instance
with nested teams, which is a policy decision, so it is not taken here.

The deadline is computed from startDate and the case type's processing period (P2W for both case types involved), so
the start moves, never the deadline. Board kvk/DqWorkQueue draws 0401 on day +7, but the measured boards count
"deadline <= today + 7" as this week and must not count 0401, so it sits on day +8 and 0393 moves to +9 to keep the
order without a tie.
