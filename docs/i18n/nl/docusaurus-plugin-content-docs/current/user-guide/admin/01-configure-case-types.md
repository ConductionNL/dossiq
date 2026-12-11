---
sidebar_position: 1
title: Zaaktypen en processen inrichten
description: Maak een zaaktype aan, leg toegestane statussen en overgangen vast, koppel termijnen en verbind de documentchecklist.
---

# Zaaktypen en processen inrichten

Een zaaktype is het sjabloon voor elke zaak van één soort: de statussen, toegestane overgangen, termijnen per status, verplichte documenten en standaarddeelnemers. In deze handleiding maak je er een vanaf nul.

## Doel

Aan het eind heb je een nieuw zaaktype aangemaakt, de statuslevenscyclus vastgelegd, een termijn ingesteld en gecontroleerd dat een nieuwe zaak de instellingen overneemt.

## Wat je nodig hebt

- De rol beheerder op de Nextcloud-omgeving.
- Het Dossiq-register geïmporteerd (zie [Dossiq-instellingen beheren](./03-admin-settings.md)).
- Een helder beeld van de statussen die je proces nodig heeft.

## Stappen

1. Scroll in de navigatie van Dossiq naar het configuratieblok en klik op **Zaaktypen**. De lijstweergave opent met de schakelaar *Kaarten / Tabel* en een knop **Item toevoegen**. (Je bereikt zaaktypen ook via **Beheerinstellingen → Dossiq** onder *Zaaktype beheer*.)

   ![Lijst met zaaktypen](/screenshots/tutorials/admin/01-configure-case-types-01.png)

2. Klik op **Item toevoegen**. Het venster voor het zaaktype opent. Vul de basis in: *Naam* (bijvoorbeeld *Vergunningaanvraag*), *Identificatie* (slug), *Omschrijving*, *Standaard vertrouwelijkheid* en *Maximale doorlooptijd* (in dagen).

   ![Venster voor een nieuw zaaktype](/screenshots/tutorials/admin/01-configure-case-types-02.png)

3. Open in het venster het tabblad **Statussen**. Voeg de statussen toe die je proces nodig heeft (*Open*, *In behandeling*, *Wachten op aanvrager*, *Beslissen*, *Afgerond*). Stel per status de *Toegestane volgende statussen* in: alleen die verschijnen in het overgangsvenster op een zaak.

   ![Statussen en overgangen](/screenshots/tutorials/admin/01-configure-case-types-03.png)

4. Open het tabblad **Termijnen**. Stel per status een duur in (bijvoorbeeld *In behandeling: 30 dagen*) en de *Waarschuwingsdrempel* (bijvoorbeeld 7 dagen). Zaken van dit type zetten hun aftelling tot de termijn bij elke overgang opnieuw.

   ![Termijnen per status](/screenshots/tutorials/admin/01-configure-case-types-04.png)

5. Open het tabblad **Documenten**. Voeg de documenttypen toe die bij elke status aanwezig moeten zijn: daarop draait de documentchecklist in de detailweergave van de zaak. Sla het hele zaaktype op met **Opslaan**.

   ![Documentchecklist](/screenshots/tutorials/admin/01-configure-case-types-05.png)

## Controle

Het zaaktype staat goed als het in de lijst **Zaaktypen** staat met het aantal statussen dat je hebt vastgelegd, een nieuwe zaak via **Zaken → Item toevoegen** met dit zaaktype start met de eerste status al ingevuld, en de aftelling tot de termijn van de zaak de duur per status van het zaaktype volgt.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| **Item toevoegen** opent een venster zonder formuliervelden | Het zaaktypeschema is niet gekoppeld. Importeer de configuratie opnieuw via [Dossiq-instellingen beheren](./03-admin-settings.md). |
| Statusovergangen op een nieuwe zaak kloppen niet met wat je hebt ingesteld | De statuskoppeling op het zaaktype is misschien opgeslagen voordat het statusschema bestond. Open het zaaktype en sla het opnieuw op. |
| De termijn geeft nooit een waarschuwing | De waarschuwingsdrempel is groter dan de duur, of het zaaktypeveld is niet gekoppeld aan het zaakschema. |
| De documentchecklist op de zaak is altijd leeg | Documenttypen staan in een apart register. Controleer of de koppeling *informatieobjecttype* onder **ZGW API Mapping** is ingesteld. |

## Meer informatie

- [Zaakbeheer](../../Features/case-management.md): het model dat zaaktypen aansturen.
- [Automatische acties](./02-automatic-actions.md): taken die ontstaan bij overgangen van het zaaktype.
