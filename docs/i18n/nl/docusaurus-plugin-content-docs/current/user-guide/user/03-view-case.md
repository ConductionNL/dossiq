---
sidebar_position: 3
title: Een zaak openen en lezen
description: Open een zaak vanuit de lijst, lees de detailweergave en loop de tabbladen in de zijbalk door.
---

# Een zaak openen en lezen

Hoe je een zaak vindt, opent en de onderdelen van de detailweergave herkent: de kop, de statustijdlijn en de tabbladen in de zijbalk (Taken, Documenten, Betrokkenen, Geschiedenis en zo verder).

## Doel

Aan het eind heb je de lijst Zaken geopend, een zaak gevonden met zoeken of filteren, de detailweergave geopend en de labels voor status, termijn en vertrouwelijkheid in de kop gelezen.

## Wat je nodig hebt

- [Dossiq voor het eerst openen](./01-first-launch.md) doorlopen.
- Minstens één zaak in het register. Anders toont de lijst *Geen items gevonden*.

## Stappen

1. Klik in de navigatie van Dossiq op **Zaken**. De lijst opent met een schakelaar *Kaarten / Tabel*.

   ![Zakenlijst](/screenshots/tutorials/user/03-view-case-01.png)

2. Wissel met de schakelaar tussen **Kaarten** en **Tabel**. Kaarten tonen een uitgebreide voorvertoning (statuslabel, termijn, avatar van de behandelaar). De tabel is compacter en handiger om een lange lijst door te kijken. Gebruik het zoekveld rechts om te filteren op titel, zaaknummer of status.

   ![Kaarten of tabel](/screenshots/tutorials/user/03-view-case-02.png)

3. Klik op een regel (of een kaart) om de zaak te openen. De detailweergave laadt met een kop: titel van de zaak, zaaknummer, statuslabel, aftelling tot de termijn en label voor vertrouwelijkheid. Rechts staat een zijbalk.

   ![Kop van een zaak](/screenshots/tutorials/user/03-view-case-03.png)

4. Loop de tabbladen in de zijbalk door. **Samenvatting** bevat de velden van de zaak. **Taken** toont alles wat aan rollen op de zaak is toegewezen. **Documenten** toont de bijgevoegde bestanden. **Betrokkenen** toont wie welke rol heeft. **Geschiedenis** is de audittrail van elke statuswijziging en bewerking. **Reacties** is het gesprek binnen de zaak.

   ![Tabbladen in de zijbalk](/screenshots/tutorials/user/03-view-case-04.png)

## Controle

Je leest de zaak goed als de kop een gevuld statuslabel toont, de aftelling een datum of "Geen termijn" laat zien, en de tabbladen in de zijbalk zonder fout reageren.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| De detailweergave opent maar is leeg | De velden van het zaakschema zijn niet gekoppeld. Zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md) en importeer de configuratie opnieuw. |
| Het statuslabel is leeg | De zaak heeft geen huidige status. Kijk in het tabblad **Geschiedenis** of er een beginstatus is gezet, of zet de zaak verder via [Een zaak door het proces leiden](./04-advance-case.md). |
| Het zoekveld vindt niets | Zoeken is standaard hoofdlettergevoelig. Wis de filters met de *X* in de zoekregel. |

## Meer informatie

- [Dashboardweergave van een zaak](../../Features/case-dashboard-view.md): de indeling van de detailpagina van een zaak.
- [Zaakbeheer](../../Features/case-management.md): het model achter zaken en hun statussen.
