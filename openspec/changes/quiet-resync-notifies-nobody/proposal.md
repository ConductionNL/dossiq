# Proposal: a quiet resync notifies nobody

## Why
A resync of 8,969 Jira cases on cloud would notify every handler and every requester again. OpenRegister now lets a flow run declare `suppressEvents` (openregister#20690): the object events of its writes report `isQuiet()`. Its own listeners (notifications, activity, webhooks, flow triggers) honour that. `caseAssigned` and the other `x-openregister-notifications` rules are dispatched by OpenRegister, so they are already silent. Four dossiq listeners tell a person something from PHP, and they did not know about the flag.

## What changes
A quiet object event is ignored by:
- `AcknowledgementOnCreateListener`: no Awb 4:3a acknowledgement for a case a resync re-imports;
- `MessageTemplateMomentListener`: no case-type message for a status, decision or close the resync replays;
- `CaseCompletedSatisfactionListener`: no satisfaction survey hand-off for a case the resync closes;
- `MilestoneStallTimerListener`: the stall timer still syncs, only the immediate stall notice is skipped.

The flag is read by method (`QuietWrite`), so on an OpenRegister without it every event reads as loud and nothing changes. Listeners that keep case data right (terms, deadlines, access, KPIs, markers) ignore the flag.

## Not in this change
`VergunningaanvraagCreatedListener` notifies the DSO triage user about unmapped activities; it acts on DSO permit applications, which no resync writes. `QuotaConsumptionListener` alerts tenant admins at the soft limit; that is an operations alert and stays.
