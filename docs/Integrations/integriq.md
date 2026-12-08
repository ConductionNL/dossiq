---
title: Integriq and the Integrations page
sidebar_position: 3
---

# Integriq and the Integrations page

You see every outside connection of Dossiq in one list, each with its current status. Integriq keeps that list. Dossiq declares which connections it has.

## What it does for you

Open the Dossiq administration settings and go to the **Integrations** tab. The section **Integrations** lists each connection. Each row shows a status:

- **Configured.** The connection is set up.
- **Limited.** The connection works in part.
- **Unconfigured.** A setting is still missing. The row says which one.
- **Unavailable.** Dossiq cannot use this connection.
- **Simulated.** A test adapter answers. Nothing leaves your instance.
- **Error.** The last test failed.

"Simulated" matters. A send through a test adapter looks successful, yet no message goes out. The list tells you so instead of hiding it.

A row with settings has an action that opens the matching settings section. A row without settings has nothing to set in Dossiq.

## Which connections Dossiq declares

The list comes from one file in Dossiq, in this order:

- ZGW APIs
- StUF-ZKN
- KCC desk
- Decision tables
- Shared mailbox
- Marketplace
- Financial system
- BRP
- Kadaster (BRK) and WOZ
- KvK
- PDOK
- Berichtenbox
- Document templates
- SmartDocuments
- Xential

## How the status stays current

Integriq works out each status itself. Dossiq reports only what it alone can see. When you test a connection, Dossiq sends the outcome to Integriq. When you save a setting a connection depends on, Dossiq asks Integriq to check that connection again.

## What it needs

**In Integriq:** the sources Dossiq talks to, such as a BRP source or a digital post source. The button **Add connection in integriq** opens Integriq's Connections page, filtered on Dossiq.

**In Dossiq:** nothing extra. The declaration ships with the app.

## When it is absent

Dossiq names Integriq as an app it needs, next to OpenRegister. Without Integriq the **Integrations** section says there is nothing to list. Connections that run through Integriq stay off. For example, a Berichtenbox send is refused and the case records why.

Dossiq still installs and runs without Integriq. Your cases and case types keep working.

## Read more

- [Berichtenbox](berichtenbox.md)
- [BRP and KvK](brp-and-kvk.md)
- [StUF-ZKN](stuf-zkn.md)
- [DSO verzoeken](dso.md)
