# enforcement-advice-page Specification

## Purpose
The enforcement advice page carries the layout board dossiq/DqEnforcement draws.

## Requirements

### Requirement: The enforcement advice page follows board DqEnforcement

The `LhsRecommendationDetail` page SHALL set `follow: false`, SHALL show the recommendation and the deviation as side
cards after the Case and Violation class cards, SHALL keep every field the former data panels showed, and SHALL title
its history card with a string that reads "Historie" in Dutch.

#### Scenario: Advice header
@e2e exclude a manifest declaration read; covered by tests/vitest/enforcementAdviceHeaderActions.spec.js ('offers "Afwijken met reden" as the deviation action', 'keeps the overflow menu and drops the Follow toggle and follower count') and tests/vitest/lhsAdvicePageBoard.spec.js ('draws no Follow control') (vitest)

- **GIVEN** an enforcement advice page
- **THEN** the header shows "Afwijken met reden" and "Meer" without a Follow toggle or follower count

#### Scenario: Side column
@e2e exclude covered by tests/vitest/lhsAdvicePageBoard.spec.js ("shows the recommendation and the deviation as side cards, in board order", "leaves only the matrix and the violation in the main column" and "titles the history card Historie, as the board does") (vitest)

- **GIVEN** an enforcement advice page
- **THEN** the side column shows Zaak, Classificatie, Aanbeveling, Afwijking en definitief and Historie, in that order
- **AND** the main column shows the matrix and the violation only

#### Scenario: Wat nu? button
@e2e exclude covered by tests/vitest/lhsAdvicePageBoard.spec.js ('drafts the pre-announcement or the warning, for every stage the card knows', 'draws the button as text only, as the board does') (vitest)

- **GIVEN** an enforcement advice page whose advice settles on a warning or a pre-announcement
- **THEN** the Wat nu? card's button reads "Waarschuwing opstellen" or "Vooraankondiging opstellen", as text without an icon
