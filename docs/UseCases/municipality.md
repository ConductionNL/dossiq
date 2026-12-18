---
title: A municipality team
sidebar_position: 2
---

# A municipality team

This page follows a team at a Dutch municipality. The team handles permits, information requests, objections and complaints. Sanne and Daan are fictitious handlers.

## Permits arrive as cases

A resident applies for an environmental permit in the Omgevingsloket. You no longer copy that application by hand. The request becomes a case in Dossiq, on the right case type and at its first status.

Dossiq ships six case types for permits, supervision and enforcement (vergunningverlening, toezicht en handhaving, VTH). They install with the app. Each one carries its statuses, roles, document types and fields.

When the applicant cannot be found in the Basisregistratie Personen (BRP), the case still opens. It is flagged for manual linking, so Sanne links the right person herself.

Dossiq watches the statutory term of each permit case. You get a warning six weeks and two weeks before the deadline. At the deadline the case is flagged as overdue. See [DSO verzoeken](../Integrations/dso.md) for the setup.

## Information requests under the Woo

A journalist asks for all documents about a road project. That is a request under the Wet open overheid (Woo). Daan opens it as a Woo request case.

The case moves step by step. Documents are gathered before they are assessed. Every document is assessed before the decision. Every partly public document is redacted first.

Each refusal ground comes from one list that an administrator keeps in Dossiq. So every assessment cites a ground the law actually has.

## Objections and appeals

A resident objects to a refused permit. The objection runs as a bezwaar case under the Algemene wet bestuursrecht (Awb). An administrator installs these case types once, on request.

You plan the hearing on the case. The advisory committee's report lands on the case too. If the resident goes to court, the beroep case type takes over. See [Bezwaar and beroep](../Features/bezwaar-beroep-workflow.md).

## Complaints

A resident complains about how a counter employee treated them. The complaint becomes a case of the shipped case type "Klacht behandeling". Its steps run from Ontvangen to Afgehandeld, with a hearing in between.

The term follows Awb chapter 9: six weeks from receipt. Your dashboard tile "My complaints" shows which of your complaints are late or due soon. Managers see recurring patterns per quarter on the process analysis page.

## Advice from other departments

A permit often needs advice from another department. Sanne sends an advice request from the case. The request gets its own number and deadline. The case shows the request until the advice is in. See [Adviesaanvragen](../Features/adviesaanvragen.md).

## Mail and letters

A resident sends extra drawings by email. Sanne files the mail on the case from Nextcloud Mail, attachments included. See [Case email integration](../Features/case-email-integration.md).

A letter to a resident can go to their Mijn Overheid Berichtenbox. See [Berichtenbox](../Integrations/berichtenbox.md).

## What your team needs

- Nextcloud with Dossiq, OpenRegister and Integriq installed.
- The connections your work needs, set up on the Integrations tab. See [Integrations](../Integrations/index.md).
