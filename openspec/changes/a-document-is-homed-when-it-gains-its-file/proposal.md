---
kind: code
---

# Proposal: a-document-is-homed-when-it-gains-its-file

## Why

On 3 December the KvK demo's registration case HR-2026-0412 showed "Bestanden 0". Its example set ships a confirmation letter the way the ministry set ships its nota: an `informatieobject` with a file, a `zaakinformatieobject` joining it to the case, and a change that sets the record's `fileId` afterwards. The file stayed in the record's own folder, so the case's Files tab, which lists the case folder, was empty.

`DocumentJoinHomingListener` homes a file only when a join is saved. In a set the join is saved before the change that names the record's file, and the repair step that homes left-over files (`MoveDocumentsIntoCaseFolders`) runs once per version, before a set is installed. Nothing homes the file after that.

## What changes

1. `DocumentJoinHomingListener` also listens to an update of an `informatieobject` whose `fileId` changed to a new file. It finds the record's joins, takes the case of the earliest one (by `registrationDate`, as the repair step does) and homes the file into it through the same `DocumentJoinHoming::home()`.
2. A record saved with the file it already had, a record without a file, and a record without a join move nothing; a file already in its case folder is not moved again (`homeDocument` answers false).

Generic: any import or set that writes a join before the record's file is named gets the same result as the ZRC.

## Rollback

Revert the commit; the listener homes on join saves only, as before.
