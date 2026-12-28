# A setStatus step takes its status name from the item

## Why

A sync that mirrors GitHub issues into dossiq cases reads a status label from each issue. The `dossiq.setStatus` step can name its status only as a literal `status` or a `role` in its config, and OpenRegister does not template generic node config, so a label-driven status has no way in. The sync would have to write the status as a plain field, which skips the transition engine.

## What changes

- `StatusMove` reads an optional `statusFrom`, a dot path into the item the step runs on. It is used only when the step names neither a literal `status` nor a `role`.
- A path that reads nothing, or a blank value, leaves the name empty, so the step refuses with `set_status_missing_status` as before and the case keeps its status.
- `DossiqTxSetStatusNode::validateConfig` accepts a step that names only `statusFrom`.

No new config is required: a step without `statusFrom` behaves exactly as before.

## Out of scope

Mapping a label to a status name (integriq's `labelStatuses` setting) and templating of other node config.

Refs ConductionNL/dossiq#10421, ConductionNL/hydra#857.
