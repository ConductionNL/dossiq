# Tasks

- [x] 1. `MandateDecisions` approves and rejects a `mandate-decision` user task, re-asks decidiq for the approver's mandate, and records the use on approval.
- [x] 2. `MandaatMatrixController::escalateApprove` and `escalateReject` use it; both refuse an anonymous caller.
- [x] 3. Unit tests for the service and the controller.
- [x] 4. mandate-matrix requirement added; mandaat-matrix approval and rerouting requirements marked superseded.
- [ ] 5. Role handover refreshes candidates of open `mandate-decision` tasks (needs an OpenRegister open-by-kind task lookup first).
