# Design: dossiq.askPerson retires onto OpenRegister's user-task node

## D1. Map, do not wrap

The deprecated node does not become a proxy that builds a user-task config and
calls the engine node. A proxy keeps two ids for one behaviour in every stored
flow and every run history. Declarations and stored flows are rewritten; the
old id only survives one release for imports.

## D2. Key mapping

| askPerson | user-task |
|---|---|
| `question` | `title` |
| `details` | `description` |
| `dueInDays: N` | `dueAt` relative to the run (`+N days`), if the engine accepts it; otherwise a dossiq pre-step renders the date (decided in task 1.2) |
| `signalKey` (default `answer`) | `outcomeKey`, written explicitly as `answer` when absent, so downstream conditions keep reading the same field |
| `assignee` | `assignee` as a typed reference (D3) |
| `assigneeFallback` | `routingFallback` as a typed reference |
| form keys | unchanged, both read through `TaskFormReader` |

## D3. Assignees

- `{{ case.assignee }}` becomes `{type: user, id: "{{ assignee }}"}`: the item
  json is the case, so the prefix is dossiq's rendering context only.
- `{{cast:<area>.gid}}` becomes a `group` reference. Whether dossiq renders the
  cast before the node runs or contributes a `cast` principal type is decided
  in task 1.3 by measuring where the cast is known; the conservative choice is
  the one that keeps resolution inside a registered resolver, because only a
  resolver lets `mayAnswer()` and the "resolves to nobody" refusal see it.
- A literal name (`bezwaarcommissie`, `behandelaars`) becomes a `group`
  reference when a group of that id exists after the register import, else a
  `role` reference through `OrganisationRolePrincipalResolver`. The repair step
  makes the same choice and reports the ones that are neither.
- The case-handler step is declared: every case step that relied on it gets
  `routingFallback: {type: user, id: "{{ assignee }}"}`. The engine gets no
  implicit fallback.

## D4. The answer bag

Downstream switches read `answer.decision`. If the user-task bag carries the
same field with the same value for a completed task, nothing downstream
changes. If not, the rewrite of each declaration also rewrites the conditions
that read it, and the repair step does the same for stored flows. Measured in
task 1.1 before any declaration moves.
