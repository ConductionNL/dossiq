---
title: OpenRegister
sidebar_position: 2
---

# OpenRegister

Elke zaak die je in Dossiq opent, wordt bewaard in OpenRegister. Dat geldt ook voor zaaktypen, statussen, rollen, taken en besluiten. Dossiq heeft geen eigen databasetabellen.

## Wat het je oplevert

- **Eén plek voor je gegevens.** Zaken staan als objecten in één register van OpenRegister, met een schema per soort gegeven.
- **Een volledige geschiedenis.** OpenRegister legt elke wijziging aan een zaak vast in zijn audittrail.
- **Gecontroleerde invoer.** Elk schema controleert wat je opslaat, zodat een zaak geen ongeldige waarde kan bevatten.
- **Zoeken.** Je doorzoekt zaakgegevens via de zoekfunctie van OpenRegister.
- **Open toegang.** Andere apps en tools lezen dezelfde gegevens via de API van OpenRegister.

Documenten blijven in Nextcloud Bestanden. De zaak verwijst ernaar.

## Wat het nodig heeft

**In OpenRegister:** niets om met de hand in te stellen. Dossiq levert zijn register en schema's mee als configuratie. De app importeert ze bij de installatie en bij elke upgrade.

**In Dossiq:** een beheerder controleert de koppeling één keer. Open de beheerinstellingen van Dossiq, tabblad **Systeem**, onderdeel **Configuratie**. Daar kies je voor elke soort gegeven het register en het schema.

## Als het ontbreekt

Dossiq werkt niet zonder OpenRegister. De app opent dan een scherm dat OpenRegister als ontbrekend noemt, met een link om het te installeren of in te schakelen. Er wordt geen zaak getoond of bewaard tot het er is.

Het tabblad **Koppelingen** noemt OpenRegister ook bij de apps die Dossiq nodig heeft. Daar zie je in één oogopslag of het geïnstalleerd is.

## Lees verder

- [Koppeling met OpenRegister](../Features/openregister-integration.md)
- [ZGW API's](zgw-apis.md), die dezelfde gegevens in de landelijke standaard tonen
