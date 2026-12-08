---
title: Decidiq
sidebar_position: 8
---

# Decidiq

You work the case in Dossiq. The formal decision is taken in Decidiq. The outcome then comes back onto the case, where you need it.

## What it does for you

- **One place for decisions.** Decidiq holds the decision, the sign-off chain and the meeting. Dossiq holds the case and its documents.
- **Mandates checked first.** A decision under mandate may only be signed by someone who holds that mandate. Dossiq asks Decidiq's mandate register before the case may move on. An unmandated signature is refused, not recorded.
- **The outcome on the case.** When Decidiq concludes, Dossiq records the outcome on the case. You read it in the **Besluitvorming** panel of the case.
- **No local shortcuts.** Dossiq never computes a decision itself. Every new decision is raised in Decidiq.

Examples of decisions Dossiq raises in Decidiq:

- A college, council or mandate decision on a besluitvorming case.
- The decision on a request under the Wet open overheid (Woo), once every document is assessed.
- The approval or renewal of a contract.

## What it needs

**In Decidiq:** the app installed, with its mandate register filled for the decisions you take under mandate.

**In Dossiq:** case types that say which decision they need. A case type lists its decision types. The besluitvorming case types ship as a package an administrator installs on request.

## When it is absent

Dossiq fails closed without Decidiq. A step that needs a decision is refused. Nothing is approved by default.

The mandate check is refused too, because nobody can confirm the mandate. The case stays where it is until Decidiq is available.

Dossiq itself still installs and runs. Cases that need no formal decision keep working.

## Read more

- [Besluitvorming workflow](../Features/besluitvorming-workflow.md)
- [Mandate matrix](../Features/mandate-matrix.md)
