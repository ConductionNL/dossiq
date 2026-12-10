---
title: BRP en KvK
sidebar_position: 5
---

# BRP en KvK

Je vindt de juiste persoon of het juiste bedrijf als je een zaak opent. Typ een burgerservicenummer (BSN) of een nummer van de Kamer van Koophandel (KvK) in de aanvragerkiezer. Dossiq zoekt het voor je op.

## Wat het je oplevert

### Een persoon op BSN

De gegevens van een persoon komen uit de Basisregistratie Personen (BRP), het landelijke register van personen. Het opzoeken gaat in twee stappen:

1. Dossiq zoekt eerst in zijn eigen register naar personen die het al kent.
2. Vindt het niemand, dan vraagt het de gekoppelde BRP. Een persoon die daar gevonden wordt, wordt in het register overgenomen.

Opzoeken op BSN is afgeschermd. Alleen gebruikers met de rol klantcontactcentrum (KCC) mogen een inwoner opzoeken. Dossiq legt elke zoekvraag vast, beantwoord of geweigerd.

### Een bedrijf op KvK-nummer

Een bedrijf zoek je op met een KvK-nummer van acht cijfers. Het volgt dezelfde twee stappen: eerst het register, daarna het gekoppelde bedrijvenregister.

### Controle op belangenverstrengeling

Een besluit in mandaat mag niet worden genomen door een familielid van de aanvrager. Dossiq controleert dat door de familierelaties van de behandelaar uit de BRP te lezen. Dat lezen loopt via Integriq.

### Vergunningaanvragen uit het Omgevingsloket

Een vergunningaanvraag uit het Omgevingsloket noemt de aanvrager. Dossiq zoekt die persoon op als het de zaak opent. Zie [DSO-verzoeken](dso.md).

## Wat het nodig heeft

**Voor opzoeken op BSN en KvK:** een personen- of bedrijvenregister dat in OpenRegister is gekoppeld, of Integriq met een BRP- of KvK-bron. Dossiq vraagt eerst de BRP- en KvK-zoekfuncties van OpenRegister. Is daar niets gekoppeld, dan vraagt Dossiq de BRP- of KvK-bron van Integriq. In beide gevallen komt de persoon of het bedrijf op dezelfde manier in het register.

**Voor de controle op belangenverstrengeling:** een BRP-bron in Integriq, gemaakt met het sjabloon Haal Centraal BRP. Een beheerder stelt `relationFields` in op die bron.

**In Dossiq:** de KCC-rol voor de gebruikers die inwoners opzoeken.

## Als het ontbreekt

- **Geen personenregister gekoppeld.** De kiezer zegt: "Er is geen personenregister gekoppeld, dus alleen personen die hier al bekend zijn worden gevonden."
- **Geen bedrijvenregister gekoppeld.** De kiezer zegt: "Er is geen bedrijvenregister gekoppeld, dus alleen bedrijven die hier al bekend zijn worden gevonden."
- **Geen relatievelden op de BRP-bron.** Het lezen voor de controle op belangenverstrengeling blijft uit. De pagina Koppelingen meldt dat op de regel BRP.
- **Een mislukte zoekvraag bij de DSO-intake.** De zaak opent toch. Ze krijgt de markering "Wacht op handmatig koppelen van de initiatiefnemer".

Op de pagina Koppelingen staat de regel KvK als niet beschikbaar. Die regel beschrijft een KvK-client binnen Dossiq, en die bestaat niet. De kiezer zoekt via OpenRegister, of via Integriq als in OpenRegister geen register is gekoppeld.

## Testgegevens

Dossiq levert fictieve testpersonen en testbedrijven mee in zijn register. Hun velden volgen de naamgeving van Haal Centraal BRP en KvK Zoeken. De testbedrijven zijn de fictieve bedrijven die de KvK zelf publiceert.

## Lees verder

- [Integriq en de pagina Koppelingen](integriq.md)
