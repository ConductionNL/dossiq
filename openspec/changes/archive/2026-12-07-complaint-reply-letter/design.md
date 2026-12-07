# Design: complaint-reply-letter

## D1. Approval by generic role

`findingApproval.genericRole` reuses the generic-role vocabulary (`omschrijvingGeneriek`) that `overdueEscalation` and the access-purpose skip rules already use. `FindingApproval` reads the case, its type and the finding together (`FindingOnCase`, which refuses a finding that is not on the case named in the URL), checks `CaseRoleHolder::holdsAny()` and PATCHes the three approval fields. The endpoint needs read access to the case (the coordinator is often not the handler) and then the role; a person without it gets 403 with the reason.

## D2. The letter through Filinq by slug

filinq's `DocumentGenerationRequestedEvent` resolves `templateSlug` + `templateNamespace` (filinq `DocumentGenerationRequestService::resolveTemplate`). `CaseDocumentGenerationService::generateFromFilinqSlug()` sends that with caller-built `data` instead of the case, and files the stored file the way every generated letter is filed (`GeneratedDocumentFiler`, type paper letter, outgoing). The block's keys follow filinq's REQ-CRT-002: `number`, `subject`, `receivedAt`, `complainantName` come from the case type's `fields`; `verdict`, `verdictLabel`, `motivation`, `date`, `signatory`, `organisation` are added by dossiq. `organisation` is the themed instance name (`OCP\Defaults::getName()`).

## D3. Section actions

`actions[]` on an overview section: `{ id, label, path, showWhen?, enabledWhen? }`. `path` must be a case endpoint (`/api/cases/{caseId}/...`); `{recordId}` is the section's record id. Conditions are `{ set?, unset? }` over the record's fields. The component posts, shows the server's sentence on refusal, and re-reads the records. `pendingAction` stays for a section that only names a waiting step.
