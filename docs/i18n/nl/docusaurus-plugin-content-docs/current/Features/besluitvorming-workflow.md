# Besluitvormingsworkflow

Dossiq ondersteunt formele besluitvorming voor het college van burgemeester en wethouders (B&W) en de gemeenteraad. Jij behandelt de zaak. Het besluit zelf wordt genomen in Decidiq.

## Wat een voorstel hier is

Een voorstel is geen apart record dat je vastlegt. Het is een zaak waarvan het zaaktype een besluit vereist.

Dat bepaalt waar je kijkt. Er is geen lijst met voorstellen en geen menu-item voor voorstellen. Je vindt een besluitvormingszaak onder **Alle zaken**, gefilterd op het zaaktype in de zijbalk. Je opent haar zoals elke andere zaak.

Alles wat het besluit nodig heeft, staat op de detailpagina van de zaak. Het paneel **Besluitvorming** toont de besluiten die voor deze zaak zijn aangemaakt, en hun uitkomsten.

## De drie zaaktypen

Dossiq levert drie vooraf ingerichte zaaktypen. Een beheerder activeert ze eenmalig vanuit de besluitvormingssjablonen.

| Zaaktype | Voor | Termijn |
|---|---|---|
| College-besluit | Een formeel besluit van het college van B&W | 30 dagen |
| Raadsbesluit | Een besluit van de gemeenteraad, met de griffier erbij betrokken | 60 dagen |
| Mandaatbesluit | Een besluit dat onder mandaat is genomen, intern gehouden | 30 dagen |

Elk zaaktype heeft eigen statussen, rollen, documenttypen en resultaattypen. Elk heeft ook een workflow, en in die workflow gebeurt het werk.

## Hoe een zaak verder gaat

De negen statussen lopen van **Voorstel opstellen** tot **Gearchiveerd**. Een behandelaar zet de zaak door. De workflow zet klaar wat elke stap nodig heeft.

1. **Voorstel opstellen.** De steller schrijft het adviesdocument.
2. **Ambtelijk advies.** Collega's voegen hun advies toe.
3. **Parafering.** De ambtenaren die moeten paraferen, doen dat. De parafeerroute loopt in Decidiq, en elke goedkeurder ziet zijn stap in de werkvoorraad die hij al leest.
4. **Gereed voor agendering.** De zaak is klaar voor de agenda van een vergadering.
5. **Geagendeerd** en **Vergadering.** Decidiq beheert de agenda en de vergadering.
6. **Besluit genomen.** De uitkomst komt terug op de zaak, onder **Besluitvorming**.
7. **Bekendmaking.** Dossiq publiceert naar DROP of LVBB.
8. **Gearchiveerd.** Het dossier wordt gesloten met de documenten gekoppeld.

## Mandaten

Een mandaatbesluit mag alleen worden ondertekend door iemand die er het mandaat voor heeft. Dossiq raadpleegt het delegatie- en mandaatregister van Decidiq voordat de zaak verder mag. Zo wordt een handtekening zonder mandaat geweigerd in plaats van vastgelegd. Zonder Decidiq op de instantie wordt de stap geweigerd, omdat niemand het mandaat kan bevestigen.

## Waar de onderdelen zitten

| Onderwerp | Eigenaar |
|---|---|
| De zaak, het zaaktype, de statussen en de documenten | Dossiq |
| Welk besluit een zaaktype nodig heeft | `caseType.decisionTypes` |
| De parafeerroute en de vergadering | Decidiq |
| De uitkomst die op de zaak wordt vastgelegd | `case.decisions` |
| Publicatie naar DROP of LVBB | Dossiq |

## Volgende stap

Activeer de besluitvormingszaaktypen via **Geavanceerd, Zaaktypen**. Open daarna **Alle zaken** en filter op het zaaktype dat je nodig hebt.
