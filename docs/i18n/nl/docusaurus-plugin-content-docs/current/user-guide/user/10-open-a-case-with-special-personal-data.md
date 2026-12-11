---
sidebar_position: 10
title: Een zaak met bijzondere persoonsgegevens openen
description: Waarom Dossiq vraagt waarom je sommige zaken opent, wat elk doel doet en hoe je behandelaar wordt als je behandeling kiest.
---

# Een zaak met bijzondere persoonsgegevens openen

Sommige zaken bevatten bijzondere categorieën persoonsgegevens: gezondheid, een strafblad, een inkomenstoets. De AVG vraagt dat elke blik op zulke gegevens een doel heeft. Dossiq legt dat doel voor je vast in de historie van de zaak, met je naam en het tijdstip.

## Wanneer Dossiq het vraagt

Dossiq vraagt het als twee dingen waar zijn:

- Het zaaktype noemt bijzondere categorieën persoonsgegevens. Een beheerder stelt die in op het tabblad Privacy van het zaaktype.
- Je bent niet de behandelaar van deze zaak.

Je bent behandelaar als de zaak aan jou is toegewezen, of als je in een behandelaarsrol bij de zaak staat. De behandelaar opent de zaak zonder de vraag. Dossiq legt voor jou "Behandeling" vast als doel, met je naam en het tijdstip, net als voor ieder ander.

## Wat je ziet

Het venster "Waarom open je deze zaak?" opent voordat er iets van de zaak te zien is. De eerste regel zegt waarom: je bent niet de behandelaar van deze zaak. Kies een doel en klik op **Openen**.

| Doel | Wat het vastlegt | Wat er verder gebeurt |
|---|---|---|
| Behandeling van de zaak | Je opent de zaak om eraan te werken. | Je wordt behandelaar van de zaak. Het venster zegt dat onder deze optie. |
| Advies of overleg over de zaak | Je geeft advies of overlegt over de zaak. | Verder niets. |
| Toezicht of een kwaliteitscontrole | Je houdt toezicht of controleert het werk. | Verder niets. |
| Een wettelijke verplichting | Een wet verplicht je om te kijken. | Verder niets. |
| Een verzoek van de betrokkene | De persoon in de zaak heeft erom gevraagd. | Verder niets. |
| Overig | Je eigen woorden, tot 500 tekens. | Verder niets. |

Dossiq vraagt het één keer per zaak per browsersessie. Sluit je het venster, dan blijft de zaak dicht. Klik op **Doel opgeven** om alsnog te antwoorden.

## Behandeling maakt je behandelaar

Kies je "Behandeling van de zaak", dan voegt Dossiq je na je bevestiging in een behandelaarsrol aan de zaak toe. De toegewezen medewerker van de zaak blijft wie het was. Je vindt jezelf terug op het tabblad Betrokkenen van de zaak.

De historie van de zaak toont dan twee regels:

- "Zaak ingezien, doel behandeling", met je naam en het tijdstip.
- "Bij het openen toegevoegd als behandelaar", met je naam en het tijdstip.

Open je de zaak de volgende keer, dan ben je de behandelaar en vraagt Dossiq het niet nog eens.

## Voor beheerders

Welke rollen de vraag overslaan, welk doel Dossiq voor hen vastlegt en welk doel de lezer behandelaar maakt, is app-configuratie, geen code. De sleutel is `access_purpose_roles` in de app-configuratie van Dossiq:

```json
{
  "skipFor": ["handler"],
  "skipPurpose": "handling",
  "assign": { "handling": "handler" }
}
```

De rollen zijn generieke rollen: de "Generieke rol" die een roltype heeft op het tabblad Rollen van het zaaktype. Dossiq koppelt een lezer met het eigen roltype van het zaaktype voor die generieke rol, of met een roltype dat alle zaaktypen delen. Geef een zaaktype een roltype met de generieke rol "handler" voordat je hierop vertrouwt.

Stel het in met `occ config:app:set dossiq access_purpose_roles --value '<json>'`. Open daarna als collega die niet de behandelaar is een zaak met bijzondere persoonsgegevens en controleer de historie.
