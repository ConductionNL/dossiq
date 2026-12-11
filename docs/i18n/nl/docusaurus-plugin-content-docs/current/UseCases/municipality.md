---
title: Een gemeentelijk team
sidebar_position: 2
---

# Een gemeentelijk team

Deze pagina volgt een team bij een Nederlandse gemeente. Het team behandelt vergunningen, informatieverzoeken, bezwaren en klachten. Sanne en Daan zijn fictieve behandelaars.

## Vergunningen komen binnen als zaak

Een inwoner vraagt in het Omgevingsloket een omgevingsvergunning aan. Je neemt die aanvraag niet meer met de hand over. Het verzoek wordt een zaak in Dossiq, op het juiste zaaktype en in de eerste status.

Dossiq levert zes zaaktypen mee voor vergunningverlening, toezicht en handhaving (VTH). Ze worden met de app geïnstalleerd. Elk zaaktype heeft zijn eigen statussen, rollen, documenttypen en velden.

Staat de aanvrager niet in de Basisregistratie Personen (BRP)? Dan opent de zaak toch. Ze krijgt een markering voor handmatig koppelen, zodat Sanne zelf de juiste persoon koppelt.

Dossiq bewaakt de wettelijke termijn van elke vergunningzaak. Je krijgt zes weken en twee weken voor de uiterste datum een waarschuwing. Op de uiterste datum wordt de zaak als te laat gemarkeerd. Zie [DSO-verzoeken](../Integrations/dso.md) voor de inrichting.

## Informatieverzoeken onder de Woo

Een journalist vraagt alle documenten over een wegenproject op. Dat is een verzoek onder de Wet open overheid (Woo). Daan opent het als zaak van het type Woo-verzoek.

De zaak loopt stap voor stap. Eerst worden de documenten verzameld, daarna beoordeeld. Elk document is beoordeeld voor het besluit. Elk deels openbaar document wordt eerst gelakt.

Elke weigeringsgrond komt uit één lijst die een beheerder in Dossiq bijhoudt. Zo noemt elke beoordeling een grond die de wet echt kent.

## Bezwaar en beroep

Een inwoner maakt bezwaar tegen een geweigerde vergunning. Het bezwaar loopt als bezwaarzaak onder de Algemene wet bestuursrecht (Awb). Een beheerder installeert deze zaaktypen eenmalig, op verzoek.

Je plant de hoorzitting op de zaak. Het advies van de adviescommissie komt ook op de zaak. Stapt de inwoner naar de rechter, dan neemt het zaaktype beroep het over. Zie [Bezwaar en beroep](../Features/bezwaar-beroep-workflow.md).

## Klachten

Een inwoner klaagt over de behandeling aan de balie. De klacht wordt een zaak van het meegeleverde zaaktype "Klacht behandeling". De stappen lopen van Ontvangen tot Afgehandeld, met een hoorzitting ertussen.

De termijn volgt Awb hoofdstuk 9: zes weken na ontvangst. De tegel "Mijn klachten" op je dashboard laat zien welke van je klachten te laat zijn of bijna verlopen. Managers zien per kwartaal terugkerende patronen op de pagina procesanalyse.

## Advies van andere afdelingen

Een vergunning vraagt vaak advies van een andere afdeling. Sanne stuurt vanuit de zaak een adviesaanvraag. De aanvraag krijgt een eigen nummer en termijn. De zaak toont de aanvraag tot het advies binnen is. Zie [Adviesaanvragen](../Features/adviesaanvragen.md).

## Mail en brieven

Een inwoner stuurt extra tekeningen per e-mail. Sanne archiveert de mail vanuit Nextcloud Mail op de zaak, met de bijlagen. Zie [E-mail bij de zaak](../Features/case-email-integration.md).

Een brief aan een inwoner kan naar de Berichtenbox van MijnOverheid. Zie [Berichtenbox](../Integrations/berichtenbox.md).

## Wat je team nodig heeft

- Nextcloud met Dossiq, OpenRegister en Integriq geïnstalleerd.
- De koppelingen die je werk nodig heeft, ingericht op het tabblad Koppelingen. Zie [Koppelingen](../Integrations/index.md).
