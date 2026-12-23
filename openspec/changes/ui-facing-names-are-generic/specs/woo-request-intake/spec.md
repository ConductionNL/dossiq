## MODIFIED Requirements

### Requirement: The term behaves as opencatalogi's did, proven on its fixtures (REQ-WTO-003)

A parity suite SHALL replay opencatalogi's statutory term scenarios against dossiq's term on a
Woo case, with a fixed clock and a fixed calendar: the start told at intake; a P28D term rolled
under Awt art. 1; one P14D extension with a reason (Woo art. 4.4 lid 2) and a second refused with
nothing changed; a suspension while clarification is awaited (Awb art. 4:15 lid 1 sub a) during
which no due moment passes, and a resume that puts the term back on the clock; and a terms report
that counts `met`, `missed`, `running` and `suspended` and answers no share when nothing is decided.
Every scenario SHALL name the opencatalogi test it mirrors.

Nothing in this requirement is code for the procedure (decision 182). The term, its extension, its
suspension and the report are the generic term engine, for every case type; what is Woo is the
term definition (28 days, one extension of 14) and the case type the report groups by. The report
SHALL classify every term instance as `met` (decided on or before its end), `missed` (ran out, or
decided after its end), `suspended` (paused) or `running`, and SHALL answer `metShare` (also
published as `withinTermPct`) as met / (met + missed) with one decimal, or null when that sum is
0. The dashboard snapshot's `withinTermPercent` SHALL follow the same rule, and the dashboard
SHALL show no figure for null.

#### Scenario: One extension, a second refused
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testTheSecondExtensionIsRefused (phpunit)
- **GIVEN** a Woo case received 2026-10-05 with `deadline` 2026-11-02
- **WHEN** the handler extends with the reason "Zienswijzen van derden" and then tries again
- **THEN** the first extension SHALL move the deadline to 2026-11-16
- **AND** the second SHALL be refused with HTTP 409 and the deadline SHALL stay 2026-11-16

#### Scenario: A suspension stops the clock and a resume restarts it
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testAPauseSuspendsTheTermAndLeavesNoDueMoment and tests/Unit/Service/Term/StatutoryTermParityTest.php::testAResumePutsTheTermBackOnTheClock (phpunit)
- **GIVEN** a running Woo term with `deadline` 2026-11-02 and a requester reachable by e-mail
- **WHEN** the handler asks for clarification on 2026-10-12 and the requester answers on 2026-10-19
- **THEN** while suspended the term SHALL report `suspended` and no reminder or expiry SHALL fire
- **AND** after the resume the `deadline` SHALL be 2026-11-09

#### Scenario: The report counts like opencatalogi's
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testTermsReportCountsEveryOutcome (phpunit)
- **GIVEN** four Woo terms in one quarter: one decided on time, one decided late, one running, one suspended
- **WHEN** the quarterly report is read for that quarter
- **THEN** the Woo case type SHALL report `met` 1, `missed` 1, `running` 1, `suspended` 1 and `metShare` 50.0

#### Scenario: A share of nothing is not full compliance
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testAShareOfNothingIsNotFullCompliance (phpunit)
- **GIVEN** two running Woo terms and none decided in the quarter
- **WHEN** the quarterly report is read
- **THEN** `metShare` for the Woo case type SHALL be null, not 100
