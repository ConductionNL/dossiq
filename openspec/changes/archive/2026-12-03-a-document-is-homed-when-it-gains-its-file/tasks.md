# Tasks: a-document-is-homed-when-it-gains-its-file

## 1. Home on the record's new file

- [x] 1.1 `DocumentJoinHomingListener` homes an `informatieobject` update with a new `fileId` into the case of its earliest join
  - Spec ref: specs/document-projection/spec.md, "A document is homed when it gains its file"
  - Files: lib/Listener/DocumentJoinHomingListener.php
  - Test: tests/Unit/Listener/DocumentJoinHomingListenerTest.php

- [x] 1.2 A file written into a record's own folder is homed into the case of the record's earliest join when the process ends (`DeferredRecordHoming`, called from `CaseFolderNodeListener`). The live check of 2.1 showed 1.1 never runs on a set install: the set writes as an OpenRegister system operation, and `MagicMapper::suppressLifecycleEvents()` withholds object events there, so neither the join nor the `fileId` change reaches the listener. Nextcloud's file events are not withheld.
  - Spec ref: specs/document-projection/spec.md, "A file written into a record's own folder is homed when the writing process ends"
  - Files: lib/Service/CaseDocuments/DeferredRecordHoming.php, lib/Listener/CaseFolderNodeListener.php
  - Test: tests/Unit/Service/CaseDocuments/DeferredRecordHomingTest.php, tests/Unit/Listener/CaseFolderNodeListenerTest.php

## 2. Live

- [x] 2.1 Live check on the KvK demo: re-install the kvk example set on a fresh stack; HR-2026-0412's Files tab lists 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx'. Nextcloud 34 + PostgreSQL 16, OpenRegister main c9ebbcb5, dossiq development 9d526635 plus this change; `occ dossiq:package:install bezwaar-beroep handelsregister-inschrijving handelsregister-mutaties handelsregister-kwaliteit`, then `occ openregister:example-set:install kvk`. Without 1.2 (development as is): the letter stayed in its record's folder, the case folder held 0 files (reproduced twice). With 1.2: the letter is in HR-2026-0412's folder, the record's `fileId` names it, the linked-rows endpoint is empty, and the Files tab reads 'Files 1' with the row 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx' (Playwright as sanne.verhoeven).
