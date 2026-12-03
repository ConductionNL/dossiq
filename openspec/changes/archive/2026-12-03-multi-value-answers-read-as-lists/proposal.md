# Multi-value answers read as lists

## Why

A case keeps its answers as `{propertyDefinition, name, value}` entries whose value is text. The edit form
(nc-vue `mergeValueArray`) stores a multi-value answer, such as a list of trade names or a multi-select of
SBI codes, as JSON text (`"[\"A\",\"B\"]"`) and reads it back for the field. The `writeObject` transition
action handed that text to `{{answers.<name>}}` as is, so a list answer reached the written object as one
string, while the spec promised the list. Found on the KVK demo (HR-2026-0412: handelsnamen and
sbiActiviteiten stored as JSON text).

## What changes

- `WriteObjectHandler::withAnswers` reads an answer whose text is a JSON list or map as that list or map
  (`WriteObjectHandler::answerValue`). Any other text, scalar JSON text and non-JSON text stay as they are.
- Storage is unchanged: the register's answer entries stay text, the edit form keeps reading them back.

## Impact

Generic: every case type whose transitions use `writeObject` gets list answers as lists. No configuration
change. No migration.
