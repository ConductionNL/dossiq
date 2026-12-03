# Tasks: a-document-is-homed-when-it-gains-its-file

## 1. Home on the record's new file

- [x] 1.1 `DocumentJoinHomingListener` homes an `informatieobject` update with a new `fileId` into the case of its earliest join
  - Spec ref: specs/document-projection/spec.md, "A document is homed when it gains its file"
  - Files: lib/Listener/DocumentJoinHomingListener.php
  - Test: tests/Unit/Listener/DocumentJoinHomingListenerTest.php

## 2. Open

- [ ] 2.1 Live check on the KvK demo: re-install the kvk example set on a fresh stack; HR-2026-0412's Files tab lists 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx'
