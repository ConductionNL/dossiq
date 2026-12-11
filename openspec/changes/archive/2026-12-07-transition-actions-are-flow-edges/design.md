# Design

The test mirrors OpenRegister's `LifecycleEdgeResolver` on the shipped files only: it reads
`edges.match`, `edges.matchIfEmpty`, `edges.where`, `edges.list` and `edges.keys` from the case
schema in `lib/Settings/dossiq_register.json`, so a change to the block changes what it checks.

A flow without `variant` counts as `standaard`: the workflowTemplate schema declares that
default, and OpenRegister fills declared defaults on save, so a stored row carries it. The
test reads the default from the schema rather than hard-coding it.

`transitions` may be a JSON string (JsonEncodedStringProperties); the test decodes it as the
edge list reader does.

The test is generic: it names no package. The KvK scenario is a second test over the
registration package, because that is the case the regression hid.
