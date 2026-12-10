---
sidebar_position: 1
title: Dossiq voor het eerst openen
description: Open Dossiq, loop de navigatie door en controleer of OpenRegister als opslag is gekoppeld.
---

# Dossiq voor het eerst openen

Een eerste blik op Dossiq: waar de app staat, wat de navigatie je biedt en hoe je ziet dat hij met OpenRegister is verbonden.

## Doel

Aan het eind heb je de app Dossiq geopend, je weg gevonden op het dashboard en in de navigatie links, en gecontroleerd dat de lijsten uit OpenRegister (Zaken, Taken, Bezwaren en zo verder) laden.

## Wat je nodig hebt

- Een Nextcloud-account op een omgeving waar de app **Dossiq** is geïnstalleerd en ingeschakeld.
- De app **OpenRegister** geïnstalleerd en ingeschakeld. Dossiq bewaart zaken, taken, besluiten en zaaktypen in OpenRegister, dus zonder OpenRegister werkt het niet.
- Het register van Dossiq en de schema's geïmporteerd. Een beheerder doet dat één keer via **Beheerinstellingen → Dossiq → Configuratie opnieuw importeren** (zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md)).

## Stappen

1. Open het appmenu van Nextcloud in de bovenbalk en kies **Dossiq**. Je komt op het dashboard.

   ![Dashboard van Dossiq](/screenshots/tutorials/user/01-first-launch-01.png)

2. Bekijk de widgets op het dashboard: *Zaken per status*, *Zaken per type*, *Mijn werk*, *Termijnwaarschuwingen*, *Herinneringen voor taken*, *Stilstaande zaken*, *Zakenkaart*. Op een nieuwe installatie staat er *Widget niet beschikbaar* tot er zaken zijn en het register volledig is ingericht.

   ![Widgets op het dashboard](/screenshots/tutorials/user/01-first-launch-02.png)

3. Open de navigatie links. De bovenste groep is je dagelijkse werk: **Dashboard**, **Mijn werk**, **Werkvoorraad** (met **Werkbord** en **Mijn werk**), **Zaken**, **Bezwaren**, **Beroepen**, **Rapportages** (**Doorlooptijd**, **Termijnbewaking**), **Kaart** en **Besluitvorming** (**Voorstellen**, **Advies**). De inrichting staat in het uitklapmenu **Instellingen**, het tandwiel onderaan de navigatie. Daar vind je **Zaaktypen**, **Organisaties**, **Goedkeuringsroutes**, **Automatische acties**, **Workflowdefinities** en de rest, met **Instellingen** als laatste.

   ![Navigatie van Dossiq](/screenshots/tutorials/user/01-first-launch-03.png)

4. Klik op **Zaken**. De lijst opent in de weergave **Lijst**, met een schakelaar voor **Lijst / Tabel / Kaarten / Kaart**, een knop **Zaak toevoegen**, een zoekveld en een filterzijbalk. Een lege installatie toont *Geen zaken gevonden*. Dat klopt tot iemand de eerste zaak aanmaakt.

   ![Zakenlijst, leeg](/screenshots/tutorials/user/01-first-launch-04.png)

## Controle

Alles staat goed als het dashboard van Dossiq zonder foutmelding verschijnt, de navigatie links de onderdelen hierboven toont, en een klik op **Zaken** (of een andere lijst) regels toont of een nette melding *Geen zaken gevonden*, geen laadfout.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| Melding "OpenRegister is niet geïnstalleerd of ingeschakeld" | Installeer en schakel de app OpenRegister in, en laad Dossiq opnieuw. |
| Lijsten laden, maar **Zaak toevoegen** opent een venster zonder velden | De import van het register van Dossiq is onvolledig. Een beheerder voert **Beheerinstellingen → Dossiq → Configuratie opnieuw importeren** opnieuw uit. |
| Dossiq staat niet in het appmenu | De app is niet ingeschakeld voor je account. Vraag een beheerder om hem in te schakelen (en controleer dat hij niet beperkt is tot een groep waar je niet in zit). |
| Alle dashboardwidgets tonen *Widget niet beschikbaar* | Het register is niet gekoppeld. Zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md). |

## Meer informatie

- [Zaakbeheer](../../Features/case-management.md): het gegevensmodel en de levenscyclus achter elke lijst.
- [Dossiq-instellingen beheren](../admin/03-admin-settings.md): registerimport, schemakoppeling, ZGW-configuratie.
