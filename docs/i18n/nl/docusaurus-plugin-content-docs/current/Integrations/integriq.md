---
title: Integriq en de pagina Koppelingen
sidebar_position: 3
---

# Integriq en de pagina Koppelingen

Je ziet elke koppeling van Dossiq met de buitenwereld in één lijst, elk met de huidige status. Integriq houdt die lijst bij. Dossiq geeft aan welke koppelingen het heeft.

## Wat het je oplevert

Open de beheerinstellingen van Dossiq en ga naar het tabblad **Koppelingen**. Het onderdeel **Koppelingen** toont elke koppeling. Elke regel heeft een status:

- **Ingericht.** De koppeling is ingesteld.
- **Beperkt.** De koppeling werkt gedeeltelijk.
- **Niet ingericht.** Er ontbreekt nog een instelling. De regel zegt welke.
- **Niet beschikbaar.** Dossiq kan deze koppeling niet gebruiken.
- **Gesimuleerd.** Een testadapter antwoordt. Er verlaat niets je omgeving.
- **Fout.** De laatste test is mislukt.

"Gesimuleerd" is belangrijk. Een verzending via een testadapter lijkt gelukt, maar er gaat geen bericht de deur uit. De lijst zegt je dat, in plaats van het te verbergen.

Een regel met instellingen heeft een actie die het bijbehorende instellingenonderdeel opent. Een regel zonder instellingen heeft in Dossiq niets om in te stellen.

## Welke koppelingen Dossiq aangeeft

De lijst komt uit één bestand in Dossiq, in deze volgorde:

- ZGW API's
- StUF-ZKN
- KCC-balie
- Beslistabellen
- Gedeelde mailbox
- Marktplaats
- Financieel systeem
- BRP
- Kadaster (BRK) en WOZ
- KvK
- PDOK
- Berichtenbox
- Documentsjablonen
- SmartDocuments
- Xential

## Hoe de status actueel blijft

Integriq bepaalt elke status zelf. Dossiq meldt alleen wat alleen Dossiq kan zien. Test je een koppeling, dan stuurt Dossiq de uitkomst naar Integriq. Sla je een instelling op waar een koppeling van afhangt, dan vraagt Dossiq Integriq om die koppeling opnieuw te controleren.

## Wat het nodig heeft

**In Integriq:** de bronnen waarmee Dossiq praat, zoals een BRP-bron of een bron voor digitale post. De knop **Koppeling toevoegen in integriq** opent de pagina Verbindingen van Integriq, gefilterd op Dossiq.

**In Dossiq:** niets extra. De opgave wordt met de app meegeleverd.

## Als het ontbreekt

Dossiq noemt Integriq als app die het nodig heeft, naast OpenRegister. Zonder Integriq zegt het onderdeel **Koppelingen** dat er niets te tonen is. Koppelingen die via Integriq lopen, blijven uit. Een verzending naar de Berichtenbox wordt bijvoorbeeld geweigerd, en de zaak legt vast waarom.

Dossiq installeert en werkt ook zonder Integriq. Je zaken en zaaktypen blijven werken.

## Lees verder

- [Berichtenbox](berichtenbox.md)
- [BRP en KvK](brp-and-kvk.md)
- [StUF-ZKN](stuf-zkn.md)
- [DSO-verzoeken](dso.md)
