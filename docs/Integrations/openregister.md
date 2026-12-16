---
title: OpenRegister
sidebar_position: 2
---

# OpenRegister

Every case you open in Dossiq is stored in OpenRegister. So are case types, statuses, roles, tasks and decisions. Dossiq has no database tables of its own.

## What it does for you

- **One place for your data.** Cases live as objects in one OpenRegister register, with a schema per kind of record.
- **A full history.** OpenRegister logs every change to a case in its audit trail.
- **Checked input.** Each schema validates what you save, so a case cannot hold a malformed value.
- **Search.** You search case data through OpenRegister's search.
- **Open access.** Other apps and tools read the same data through OpenRegister's API.

Documents stay in Nextcloud Files. The case points to them.

## What it needs

**In OpenRegister:** nothing to set by hand. Dossiq ships its register and schemas as configuration. The app imports them on install and on every upgrade.

**In Dossiq:** an administrator checks the mapping once. Open the Dossiq administration settings, tab **System**, section **Configuration**. There you choose the register and the schema for each kind of record.

## When it is absent

Dossiq cannot run without OpenRegister. The app opens on a screen that names OpenRegister as missing, with a link to install or enable it. No case is shown or stored until it is there.

The **Integrations** tab also lists OpenRegister under the apps Dossiq needs. You see there at a glance whether it is installed.

## Read more

- [OpenRegister integration](../Features/openregister-integration.md)
- [ZGW APIs](zgw-apis.md), which present the same data in the national standard
