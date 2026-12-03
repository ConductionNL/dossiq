---
kind: code
depends_on: []
---

# Proposal: a-report-without-an-account-is-a-case-type

## Why

Capability row **13.33**, area Access and privacy, rated `no`: "Report
accepted without an account, unmasked only by a named custodian." The Wet
bescherming klokkenluiders obliges every employer with fifty people or more,
municipalities included, to run an internal reporting channel that keeps the
reporter's identity away from anyone not named to hold it, and to answer
within statutory terms.

Portaliq built the surface (`a-report-without-an-account-and-a-custodian-who-may-reveal-it`,
archived 2026-09-28): a report with no account and no address, a receipt code
shown once, a two-way thread against that code, contact details stored apart
from the report, a reveal only the named custodian may grant, and the terms
shown to the reporter. Its proposal hands dossiq one half: "dossiq declares
the report as a case type: which custodian role may reveal, what the
acknowledgement and feedback terms are, and which fields are shown back to the
reporter. It never renders the surface and never holds the credential. A
reveal reaches it as an event."

Nothing on dossiq `development` carries that half (checked 2 Dec 2026: no
change cites 13.33, no case type declares `portalReportDeclaration`).
Handed over by portaliq `competitor-parity-2026-09` task 16.

## What changes

All of it is case type configuration, named by what it does, not by the
procedure (decision 182).

- The `caseType` schema gains `portalReportDeclaration`, the object portaliq
  reads (`ReportTermsService::DECLARATION`): `custodianGroup` (the group whose
  members may reveal), `handlerGroup` (who may read and answer on the thread),
  `acknowledgementDays` and `feedbackDays` (the terms the reporter sees).
- The resident contribution declares which case fields and notes are shown
  back to the reporter on the thread (portaliq REQ-RWA-003 shows only what the
  contribution declares visible); the key follows portaliq's contribution
  contract when this is built.
- A report received from portaliq opens a case of the case type that declares
  it, with no requester, no `portalSubject` and no party: the case holds the
  report reference only.
- Dossiq listens for portaliq's `PortalReportRevealedEvent` and records the
  reveal on the case's timeline as an internal entry (who asked, the custodian,
  the motivation, the time, which fields), visible to the custodian group only.
  The revealed identity is kept under the case type's retention rules
  (ADR-047); dossiq does not copy it onto the case.
- The example sets ship one case type declaring it ("Melding van een
  vermoeden van een misstand", acknowledgement 7 days, feedback 91 days),
  as configuration a municipality or a company copies.

## Not in this change

- The reporting surface, the receipt code and the thread: portaliq's.
- Investigating the report: an ordinary case once received.
- The external channel at the Huis voor Klokkenluiders.
- Anonymising an attached document: filinq.

## Size

M.
