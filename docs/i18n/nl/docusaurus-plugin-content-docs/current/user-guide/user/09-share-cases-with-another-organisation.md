---
sidebar_position: 9
title: Zaken delen met een andere organisatie
description: Deel zaken via federatie met een organisatie op een andere Nextcloud-instantie (een heel zaaktype, één vertrouwelijke zaak of automatisch via een regel) en lees of bewerk ze over de federatie heen.
---

# Zaken delen met een andere organisatie

Zaken in Dossiq staan in OpenRegister, en OpenRegister kan **federeren**: objecten delen met een organisatie op een *andere* Nextcloud-instantie, zoals Nextcloud al bestanden deelt tussen servers. Na het federeren ziet de andere organisatie je zaken als eigen, live zaken. Ze openen in de lijst, op de kaart en op detailpagina's. Als je het toestaat, kan de andere organisatie ze ook bewerken. Elke wijziging wordt dan direct teruggeschreven naar jouw instantie.

Deze handleiding laat de drie manieren van delen zien, en hoe de andere kant de gedeelde zaken gebruikt.

## Doel

Aan het eind heb je twee instanties gekoppeld, een heel zaaktype gedeeld, één vertrouwelijke zaak los gedeeld, een zaak over de federatie heen bewerkt en een flow ingericht die passende zaken automatisch deelt.

## Wat je nodig hebt

- Twee Nextcloud-instanties, elk met Dossiq en OpenRegister, die elkaar via HTTPS kunnen bereiken.
- Op elke instantie ben je beheerder van de organisatie (zie [Beheerinstellingen](../admin/03-admin-settings.md)).
- De twee instanties zijn **vertrouwde servers** van elkaar (in Nextcloud via *Instellingen → Beheer → Delen → Federatie*), zodat ze gefedereerde delingen kunnen uitwisselen.

## 1. De organisaties koppelen

Elke organisatie heeft een **federatieadres** in de vorm `slug@host`: de slug van de organisatie in OpenRegister plus de host van de instantie, bijvoorbeeld `bauamt@stadt-b.example`. Je deelt *naar* dat adres. Controleer het adres van de organisatie waarmee je wilt delen voordat je begint.

## 2. Een heel zaaktype delen

Gebruik dit als de hele set gedeeld moet worden, bijvoorbeeld alle zaken van het type **Freedom of Information Request** of alle Woo-publicaties.

1. Open het register of schema waar het zaaktype bij hoort.
2. Kies **Delen → Met een andere organisatie**.
3. Kies **bereik = schema** (het zaaktype), zet de **rechten** op *Lezen* of *Lezen en schrijven* en vul het doeladres `slug@host` in.
4. Bevestig. Er wordt een deling met dat bereik gemaakt en via OCM aan de andere organisatie aangeboden.

De andere organisatie accepteert de deling en de zaken verschijnen live aan haar kant. Omdat dit een deling over het hele schema is, worden **zaken die als vertrouwelijk zijn gemarkeerd automatisch achtergehouden**. Een deling van een heel zaaktype kan dus nooit een vertrouwelijke zaak lekken.

## 3. Eén vertrouwelijke zaak delen

Zaken hebben een **vertrouwelijkheidsniveau**. Moet alleen één bepaalde (mogelijk vertrouwelijke) zaak naar een partner:

1. Open de zaak.
2. Kies **Delen → Met een andere organisatie**.
3. Het bereik is **object** (alleen deze zaak). Stel de rechten en het doeladres `slug@host` in.
4. Bevestig.

Alleen precies die zaak wordt gedeeld. Niets anders uit het zaaktype, vertrouwelijk of niet.

## 4. Lezen en bewerken over de federatie heen

Op de ontvangende instantie gedragen de gedeelde zaken zich als lokale zaken. Je kunt ze gewoon tonen in een lijst, filteren, op de kaart zien en openen. Ze tonen altijd de **actuele** stand: lezen gebeurt live, het is geen kopie.

Heb je **Lezen en schrijven** toegekend, dan kan de partner een gedeelde zaak bewerken. Het opslaan wordt teruggeschreven naar *jouw* instantie: de bronzaak verandert en de wijziging komt aan beide kanten in de audittrail. Een gefedereerde bewerker kan alleen schrijven in de organisatie die deelt. Een bewerking kan dus nooit ergens een zaak neerzetten waar die niet hoort.

## 5. Automatisch delen via een regel (een flow)

In plaats van zaak voor zaak te delen, laat je een **flow** het werk doen. Voeg op het schema van het zaaktype een actie `federate-share` toe aan `x-openregister-flows` en geef de flow een voorwaarde die bepaalt welke zaken meedoen:

```json
{
  "x-openregister-flows": [
    {
      "name": "share-published-woo",
      "trigger": "updated",
      "actions": [
        { "type": "federate-share", "sharedWith": "partner@stadt-b.example", "permissions": "read" }
      ]
    }
  ]
}
```

Nu wordt elke zaak die aan de voorwaarde van de flow voldoet (bijvoorbeeld *gepubliceerd* en *openbaar*) met de partnerorganisatie gedeeld zodra ze aan de voorwaarde voldoet, zonder handmatige stap. De actie is idempotent: een zaak opnieuw opslaan maakt nooit dubbele delingen.

## Intrekken

Open de lijst met federatieve delingen van de organisatie en **trek** een deling **in**. De toegang stopt direct: het token wordt ongeldig en de live weergave bij de partner wordt leeg.

## Zie ook

- OpenRegister → **Federatie** (concept, API-referentie en beveiligingsmodel).
- [Zaken op de kaart bekijken](./04-see-cases-on-the-map.md): gefedereerde zaken met een geometrie staan ook op de kaart van de partner.
