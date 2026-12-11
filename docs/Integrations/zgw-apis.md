---
title: ZGW APIs
sidebar_position: 4
---

# ZGW APIs

Other case systems can read and write your Dossiq cases over the national standard for case work. That standard is the set of Zaakgericht Werken (ZGW) APIs from VNG Realisatie. A system that speaks ZGW needs no custom link to Dossiq.

## What it does for you

Dossiq acts as a ZGW provider. It offers these APIs:

| API | What another system does with it |
| --- | --- |
| Zaken API | Reads and changes cases and their statuses. |
| Catalogi API | Reads your case types. |
| Documenten API | Reads and uploads case documents, including the file itself. |
| Besluiten API | Reads and registers decisions. |
| Autorisaties API | Registers an API client and its scopes. |
| Notificaties API | Subscribes to changes, such as a new case. |

Dossiq keeps its data in English field names in OpenRegister. The ZGW APIs use Dutch names, such as `zaak` and `uiterlijkeEinddatumAfdoening`. A mapping translates between the two in both directions. So you keep one data set, and an outside system sees the standard.

Dossiq publishes the OpenAPI description of each API. A developer finds the list at `/apps/dossiq/api/zgw/openapi`.

Dossiq is tested against the VNG test collections for these APIs.

## What it needs

**In Dossiq:** a register and a case schema. Set them under **System**, section **Configuration**. The mappings ship with the app.

To change a mapping, open the administration settings, tab **Advanced**, section **ZGW API connection**. There you see each mapping between Dossiq fields and ZGW fields. You can edit a mapping or reset it to the shipped version.

**On the other side:** an API client registered through the Autorisaties API. Each client gets only the scopes you grant it.

## When it is absent

Without a register or a case schema, the ZGW row on the Integrations page shows what is missing. The APIs then have no cases to serve.

A client without the right scope is refused. For example, reopening a closed case needs its own scope.

## Read more

- [ZGW API compliance](../Features/zgw-apis.md)
- [OpenRegister](openregister.md)
- [StUF-ZKN](stuf-zkn.md), for older systems that do not speak ZGW
