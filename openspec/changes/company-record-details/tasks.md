# Tasks: company-record-details

- [x] **T1**: `register.d/25-brp-kvk.json` kvkCompany 1.9.0 declares the fields — PHPUnit `BrpKvkRegisterSetsTest`
- [ ] **T2**: workspace-demo kvk seed writes them on Bakkerij De Gouden Korst; measured on kvk-PtCompany
  - 6 Dec 2026 (live-5): the seed half is done in Dossiq's kvk set (`bedrijf-goudenkorst`), the record the workspace-demo kvk seed installs. Live on NC 34.0.6 + PostgreSQL 16, OpenRegister main, `occ openregister:example-set:install kvk`: the stored kvkCompany 90412736 reads back every new field (tradeNames, registrationChannel, activityDescription, representationNote, contactDetails, pendingChange reportedOn 2026-12-01 HR-2026-0431, activity codes 10.71/47.24/47.81 with kind and note, one establishment with tradeNames, postalAddress and addressShielding), so none was dropped on save. Unit test `KvkCompanyRecordDetailsTest`. Left: the PtCompany render, which is portaliq's (details-from-linked-record).
