---
title: DSO verzoeken
sidebar_position: 9
---

# DSO verzoeken

A permit request from the Omgevingsloket becomes a case in Dossiq without retyping. The Omgevingsloket is the national counter of the Digitaal Stelsel Omgevingswet (DSO). You start working on the request on the day it arrives.

## What it does for you

### A request becomes a case

Integriq receives the request (verzoek) from the DSO and maps it. It names the case types that fit. Dossiq then opens the case:

- on the first of those case types that exists on your instance,
- at that case type's first status,
- with the request's reference on the case.

Dossiq looks the applicant up in the Basisregistratie Personen (BRP). When that lookup fails, the case still opens. It is flagged "Awaiting manual initiator linking", so a handler links the right person.

### The term is watched

A daily job checks the deadline of every DSO case. You get a notice six weeks and two weeks before the deadline. At the deadline the case is flagged "Overdue". Its status cannot move until the case is escalated.

### Status changes are announced

Each status change of a DSO case raises an event. It carries the request reference, the old and new status, the time and the user. For a granted or refused permit it also carries the link to the decision. An app connected to the DSO can report that status back to the applicant's request.

### Forwarding

A request can belong to another competent authority. A handler can forward the case to that authority, and Dossiq announces the forward as an event.

### Case types for the work

The app installs six case types for permits, supervision and enforcement (VTH). They give a DSO request a case type to land on.

## What it needs

**In Integriq:** the DSO source and its `dso_verzoek` schema. Integriq receives and maps the requests.

**In Dossiq:** nothing by hand in most cases. The package `dso-intake` installs itself with Dossiq. It points the setting `dso_vergunningaanvraag_schema` at Integriq's `dso_verzoek` schema. An administrator's own value is kept, an empty one included.

## When it is absent

- **No Integriq, or no `dso_verzoek` schema.** The `dso-intake` package is refused and names Integriq. Dossiq tries again on the next upgrade.
- **The setting is empty.** No DSO request becomes a case. Nextcloud's administration overview warns under "Dossiq DSO intake".
- **An administrator emptied the setting.** That choice turns DSO intake off. An upgrade does not turn it back on.

## Read more

- [BRP and KvK](brp-and-kvk.md)
- [Integriq and the Integrations page](integriq.md)
- [VTH workflow configuration](../Features/vth-workflow-configuration.md)
