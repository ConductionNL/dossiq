# Delta: voorbeeldzaken-navigation

## MODIFIED Requirements

### Requirement: The policy note's header offers the paraaf buttons in the reader's language
The case page MUST offer three generic header actions, Initial (`route-sign`), Initial with a remark
(`route-sign-with-remark`) and Back to the writer (`route-return`), translated through the app catalogue (Dutch: Paraaf
zetten, Paraaf met opmerking, Terug naar opsteller). They MUST show only while the reader is the person on an open step
of the route decidiq holds for the case (`yourTurn` on `GET /api/cases/{caseId}/approval-route`). The beleidsnota case
type MUST place Terug naar opsteller and Paraaf met opmerking in its header and Paraaf zetten as its primary action, and
MUST NOT declare paraaf `transitionActions`: a paraaf does not move the note's status.

#### Scenario: A Dutch reader on turn sees the board's buttons
- GIVEN the beleidsnota package and the voorbeeldzaken example set installed, and Annemiek, on turn at step 3, reading Dutch
- WHEN she opens MVZ-2026-4021
- THEN the header MUST show Terug naar opsteller and Paraaf met opmerking
- AND the primary button MUST read Paraaf zetten
- AND Paraaf met opmerking and Terug naar opsteller MUST ask for a remark before they act

#### Scenario: A reader who is not on turn sees no paraaf buttons
- GIVEN the same note and Wouter, its writer, whose step is done
- WHEN he opens MVZ-2026-4021
- THEN the header MUST NOT show the three paraaf buttons

#### Scenario: An English reader sees English labels
- GIVEN the same note and Annemiek reading English
- WHEN she opens it
- THEN the buttons MUST read Back to the writer, Initial with a remark and Initial

## ADDED Requirements

### Requirement: The signer on turn acts from the note's header
`POST /api/cases/{caseId}/approval-route/actions` with `act` `sign` or `return` and an optional `comment` MUST record the
reader's act on their own open step in decidiq: `sign` with the verb that completes the stage's type (endorsement:
endorsed, advisory: advised with the comment as advice, decisive and others: approved), `return` as returned with the
comment as its reason. It MUST refuse (400, with the reason) an unknown act, a return without a reason, and a reader who
is not the person on an open step, including a step whose stage names nobody but whose route step names someone else;
it MUST answer 404 for a case the reader may not read. The case MUST keep its status; the route walks on.

#### Scenario: The director initials the note
- GIVEN Annemiek on turn at step 3 (endorsement) of MVZ-2026-4021
- WHEN she presses Paraaf zetten
- THEN decidiq MUST record an endorsed action by her at step 3
- AND Parafen MUST show her step signed and the director-general's step waiting
- AND the note MUST stay in its status

#### Scenario: Somebody else cannot initial
- GIVEN Wouter, who may read MVZ-2026-4021 but is not on turn
- WHEN he posts `act: sign`
- THEN the endpoint MUST answer 400 and decidiq MUST record nothing

