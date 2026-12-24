# Tasks

- [x] 1. `MandateDecisions` approves and rejects a `mandate-decision` user task, and re-asks decidiq for the approver's mandate.
- [x] 1b. `MandateDecisionUseListener` records the use on the committed terminal event of an approved mandate-decision task.
- [x] 2. `MandaatMatrixController::escalateApprove` and `escalateReject` use it; both refuse an anonymous caller.
- [x] 3. Unit tests for the service and the controller.
- [x] 4. mandate-matrix requirement added; mandaat-matrix approval and rerouting requirements marked superseded.
- [x] 5. Role handover refreshes candidates of open `mandate-decision` tasks (RoleHandoverListener -> RoleHandoverJob -> MandateDecisionPools; needs OpenRegister `findOpenByKind`, openregister feature/task-find-open-by-kind-cc7).
