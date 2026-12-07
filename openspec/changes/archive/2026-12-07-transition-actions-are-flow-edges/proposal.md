# A case type's transition buttons are edges of its active flow

## Why

On 7 Dec 2026 the KvK registration case HR-2026-0412 (stage Beoordeling) lost its header
buttons Aanvulling vragen, Weigeren and Inschrijving bevestigen. Since #8543 a case moves on
OpenRegister's `edges` lifecycle: the case schema reads its moves from the case type's active
`workflowTemplate`, and nextcloud-vue shows a transition header action only while
OpenRegister's `/available-actions` offers its move. The demo still ran OpenRegister
2247d085 (5 Dec), which predates the edges mode (openregister#12805 to #13376), so the case
was offered no edge-backed move and every transition button stayed hidden. dossiq's code was
right; the pin was behind it.

Nothing in dossiq says so. A case type can list a `transitionActions` entry whose `to` no edge
of its flow reaches, or ship a flow the edges block cannot select (wrong case type, inactive,
another route), and the button silently never appears.

## What changes

- A unit test reads the case schema's `edges` block and every shipped package and holds each
  case type that declares `transitionActions` to it: exactly one active flow on the default
  route is selected the way OpenRegister selects it, and every action's `to` is the target of
  one of that flow's edges.
- The KvK registration scenario is pinned: a case in Beoordeling has exactly three outgoing
  edges, and they are the three header actions its handler sees.
- The OpenRegister floor of the edges lifecycle (openregister d314af4d, #13376) is written
  down in the edges change's tasks, so a demo pin can be checked against it.

## Out of scope

The demo pin itself (workspace-demo demos/kvk/apps.env, handed to the coordinator).
