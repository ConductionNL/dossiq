---
title: Berichtenbox
sidebar_position: 6
---

# Berichtenbox

Je stuurt een inwoner een brief in de Berichtenbox van MijnOverheid, direct vanuit de zaak. De brief staat op de zaak, en je ziet of hij is aangekomen.

## Wat het je oplevert

Open een zaak waarvan de aanvrager een adres voor digitale post heeft. Bij de acties bovenaan vind je **Digitale post versturen**. Die opent een venster om de brief te schrijven, met een bijlage als je wilt.

- **Gecontroleerd voor verzending.** Dossiq controleert het burgerservicenummer (BSN) met de elfproef. Onderwerp en tekst mogen niet leeg zijn. De tekst moet platte tekst zijn.
- **Op de zaak vermeld.** Elk bericht dat voor een zaak is verstuurd, staat bij die zaak.
- **De bezorging komt terug.** Integriq meldt elke statuswijziging, ook een mislukking. De zaak maakt onderscheid tussen "verstuurd" en "bezorgd".
- **Weigeringen in gewone taal.** Weigert de leverancier, dan toont het venster diens eigen reden. Je leest welke inloggegevens ontbreken, niet alleen dat verzenden mislukte.

De Berichtenbox kent geen leesstatus. Dossiq beweert er daarom ook geen.

## Wat het nodig heeft

**In Integriq:** een bron voor digitale post. Integriq stuurt de brief via die bron naar MijnOverheid.

**In Dossiq:** de naam van die bron. Een beheerder stelt die in op de opdrachtregel:

```bash
occ config:app:set dossiq digital_post_source --value <slug>
```

Vervang `<slug>` door de slug van de bron voor digitale post in Integriq.

## Als het ontbreekt

- **Geen bron ingesteld, of geen Integriq.** Een verzending wordt geweigerd met de code `provider-not-configured`. Het bericht wordt vastgelegd als niet verstuurd, en de zaak legt vast waarom. Dossiq doet nooit alsof een verzending is gelukt.
- **Er is een testadapter ingesteld.** Noemt de sleutel `berichtenbox_adapter` de mockadapter, dan lijkt een verzending te lukken. Er bereikt geen bericht MijnOverheid. De pagina Koppelingen toont de regel Berichtenbox dan als gesimuleerd. Maak de sleutel leeg om de adapter van Integriq terug te krijgen.

## Lees verder

- [Integriq en de pagina Koppelingen](integriq.md)
- [BRP en KvK](brp-and-kvk.md)
