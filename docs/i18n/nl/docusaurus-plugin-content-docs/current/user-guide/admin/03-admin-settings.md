---
sidebar_position: 3
title: Dossiq-instellingen beheren
description: "Loop de instellingenpagina Beheer > Dossiq door: versie, registerconfiguratie, ZGW-koppeling, kaartlagen en AI-functies."
---

# Dossiq-instellingen beheren

De pagina **Beheerinstellingen → Dossiq** is de ene plek voor alles wat je één keer instelt en daarna vergeet: de versiebalk, de koppeling met OpenRegister, de ZGW API-koppeling, GIS-kaartlagen en de schakelaars voor AI-ondersteunde verwerking.

## Doel

Aan het eind heb je de pagina met beheerinstellingen geopend, de Dossiq-configuratie opnieuw geïmporteerd, de koppeling van register en schema's gecontroleerd en de ZGW-koppelingstabel herkend.

## Wat je nodig hebt

- De rol beheerder op de Nextcloud-omgeving.
- De app OpenRegister geïnstalleerd en bereikbaar.

## Stappen

1. Open **Beheerinstellingen → Dossiq** (linkernavigatie onder *Beheer*). De kop luidt *Beheerinstellingen: Dossiq* en de pagina heeft vijf onderdelen: *Versie-informatie*, *Configuratie*, *Zaaktype beheer*, *Kaartlagen*, *ZGW API Mapping*, *AI-ondersteunde verwerking*.

   ![Startpagina van de beheerinstellingen](/screenshots/tutorials/admin/03-admin-settings-01.png)

2. De kaart **Versie-informatie** toont de geïnstalleerde versie (bijvoorbeeld *Dossiq 0.2.0*) en een label **Actueel**. Klik op **Configuratie opnieuw importeren** om de import in OpenRegister (opnieuw) te draaien. Dat is nodig bij de eerste installatie en telkens als een Dossiq-release de schema's bijwerkt. Controleer de melding dat het gelukt is.

   ![Configuratie opnieuw importeren](/screenshots/tutorials/admin/03-admin-settings-02.png)

3. Scroll naar **Configuratie**. Kies het *Register* (bijvoorbeeld *Dossiq*) in de eerste keuzelijst. De overige velden (*Zaakschema*, *Statusschema*, *Rolschema*, *Resultaatschema*, *Besluitschema*, *Zaaktypeschema*, *Statustypeschema*) vullen zich dan automatisch vanuit het register. Klik op **Opslaan** om ze te bewaren.

   ![Koppeling van register en schema's](/screenshots/tutorials/admin/03-admin-settings-03.png)

4. Scroll naar **ZGW API Mapping**. Elke regel koppelt een OpenRegister-schema aan een Nederlandse ZGW API-resource (*zaak*, *zaaktype*, *status*, *statustype*, *resultaat*, *resultaattype*, *rol*, *roltype*, *eigenschap*, *besluit*, *besluittype*, *informatieobjecttype*). Klik op **Bewerken** om er een te koppelen. Regels met *Niet geconfigureerd* worden door de ZGW API-endpoints overgeslagen.

   ![ZGW API-koppelingstabel](/screenshots/tutorials/admin/03-admin-settings-04.png)

5. Scroll naar **Kaartlagen** en **AI-ondersteunde verwerking**. Gebruik **Laag toevoegen** of **PDOK-presets** om WMS/WFS-lagen toe te voegen aan de kaart met zaaklocaties. Het AI-onderdeel zet functies aan of uit voor documentclassificatie, extractie, vraag en antwoord, samenvatten, routering en beslisondersteuning (elk draait tegen het ingestelde LLM-endpoint).

   ![Onderdelen voor kaart en AI](/screenshots/tutorials/admin/03-admin-settings-05.png)

## Controle

Dossiq staat goed als *Versie-informatie* *Actueel* toont, elke keuzelijst onder *Configuratie* een waarde heeft (geen lege), *Zaaktype beheer* zijn lijst laadt, en **ZGW API Mapping** minstens *zaak*, *zaaktype*, *status* en *statustype* ingesteld heeft.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| **Configuratie opnieuw importeren** geeft een fout | Open Nextcloud → Instellingen → Logboek en lees de fouten van `ImportHandler` in OpenRegister. Meestal gaat het om een schema met een ongeldig type: herstel de configuratie-JSON en draai opnieuw. |
| De keuzelijsten voor schema's zijn leeg | Het register is nog niet geïmporteerd. Klik eerst op **Configuratie opnieuw importeren** en ververs daarna de pagina. |
| De ZGW-koppelingstabel toont alleen *Niet geconfigureerd* | Koppel elke regel met de hand, of gebruik de knop **Opnieuw instellen** om de standaardwaarden terug te zetten. De regel *zaak* is het minimum voor de ZGW API. |
| Het onderdeel kaartlagen toont de waarschuwing "Geen kaartlagen geconfigureerd" | Klik op **PDOK-presets** om de standaard Nederlandse PDOK-lagen in één klik toe te voegen. |
| AI-functies zijn zichtbaar maar reageren nooit | Het AI-endpoint is niet op serverniveau ingesteld. Controleer de instellingen van Nextcloud Assistant of het LLM. |

## Meer informatie

- [Beheer](../../Features/administration.md): de pagina die deze handleiding beschrijft.
- [Beheerinstellingen](../../Features/admin-settings.md): overzicht van de velden.
- [Zaaktypen en processen inrichten](./01-configure-case-types.md): wat je hierna inricht als de instellingen staan.
