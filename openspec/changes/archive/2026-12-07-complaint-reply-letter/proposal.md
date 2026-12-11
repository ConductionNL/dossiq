---
kind: code
depends_on: []
---

# Proposal: complaint-reply-letter

Board DqComplaints, card Oordeel and step 5 Antwoordbrief: the handler picks a verdict, it "first goes to the complaints coordinator for approval", then the handler writes the reply letter to the complainant from the template. dossiq#8764 and #8767 drew the inline verdicts, the muted Antwoordbrief line and a disabled 'Antwoordbrief maken'; filinq#2711 shipped the template 'Antwoord op klacht' (slug `antwoord-op-klacht`, namespace `dossiq`) that renders from a `complaint` block. What is missing is dossiq's half: the approval and the button that makes the letter (helper-dossiq-1 05:29Z, helper-filinq-1 05:46Z in COORDINATOR-QUEUE).

## What changes

1. **Approval is configuration.** A case type MAY declare `findingApproval: { genericRole }`. A finding on a case of that type waits for approval by a person who holds that generic role on the case (`CaseRoleHolder`), once. The finding records `approvedBy`, `approvedByName` and `approvedAt`. The complaint type declares `coordinator` (its Klachtencoördinator, the role it already escalates to).
2. **The letter is configuration.** A case type MAY declare `findingLetter: { template: { slug, namespace }, block, fields }`. `POST /api/cases/{caseId}/findings/{findingId}/letter` renders that Filinq template over a block filled from the case (per key, the first listed case field holding a value) plus the finding's verdict, label and motivation, today's date, the approver as signatory and the instance's name as organisation, and files it on the case as an outgoing letter (`CaseDocumentGenerationService`, the same filing as the Generate document action). The letter waits for approval when the type asks for it, and a finding gets one letter (`letter`, `letterAt` on the finding).
3. **The card's buttons.** An overview section MAY declare `actions`: buttons that post to a case endpoint with the record's id, drawn by `showWhen` and enabled by `enabledWhen` over the record's fields. The complaint's Oordeel card declares 'Oordeel goedkeuren' (while a recorded verdict is not approved) and 'Antwoordbrief maken' (enabled once approved, gone once the letter is made), and rows 'Goedgekeurd door' and 'Brief gemaakt'.

No procedure name enters code: the services are named by what they do (finding approval, finding letter); the complaint wiring is data in the register (decision 182).

## Out of scope

- Sending the letter to the complainant (checklist "Send the reply letter"): the filed letter goes out through the case's existing outgoing-letter paths.
- Moving the case to the Antwoordbrief status on approval: the status move stays the handler's.
- Four-eyes between handler and coordinator beyond the role: a coordinator who is also the handler may approve; a product rule for that would be its own change.
