---
sidebar_position: 8
title: Een inspectiechecklist doorlopen
description: "Gebruik de matrix van de Handhavingsstrategie op een zaak: leg waarnemingen vast, krijg een aanbevolen sanctie en wijk af als het nodig is."
---

# Een inspectiechecklist doorlopen

De module *Handhavingsstrategie* van Dossiq maakt van de matrix van de LHS (*Landelijke Handhavingsstrategie*) een interactieve checklist. Inspecteurs leggen waarnemingen vast in de matrix. Dossiq zoekt de aanbevolen sanctie op. De inspecteur kan daarvan afwijken, met een motivering.

## Doel

Aan het eind heb je een zaak geopend die een inspectie vraagt, de LHS-checklist doorlopen, een aanbevolen sanctie gekregen en een afwijking vastgelegd als je van de aanbeveling bent afgeweken.

## Wat je nodig hebt

- [Een zaak openen en lezen](./03-view-case.md) doorlopen.
- Een LHS-matrix ingericht onder **Handhavingsstrategie** (een beheerder richt die in: zie [Bezwaar-beroep workflow](../../Features/bezwaar-beroep-workflow.md) en de featurepagina over de LHS).
- Een zaaktype dat de LHS-workflow start (meestal *Toezicht* of *Handhaving*).

## Stappen

1. Open de zaak vanuit **Zaken** of **Mijn werk**. Kies in de zijbalk het tabblad **Inspectie** (of klik in het menu Acties op **Checklist starten**). De checklist toont de assen van de matrix: meestal *Gedrag van de overtreder* op de ene as en *Gevolgen van de overtreding* op de andere.

   ![Start van de inspectiechecklist](/screenshots/tutorials/user/08-inspection-checklist-01.png)

2. Leg op elke as een waarneming vast. De matrix is een raster van 4×4. De inspecteur kiest per as één cel. Voeg per cel notities toe: die worden onderdeel van de audittrail van de zaak.

   ![Waarnemingen vastleggen](/screenshots/tutorials/user/08-inspection-checklist-02.png)

3. Klik op **Aanbeveling ophalen**. Dossiq zoekt de aanbevolen sanctie op in de ingerichte matrix: meestal een van *Waarschuwing*, *Bestuurlijke boete*, *Last onder dwangsom*, *Bestuursdwang*. De aanbeveling staat er met de onderbouwing bij.

   ![Aanbevolen sanctie](/screenshots/tutorials/user/08-inspection-checklist-03.png)

4. Neem je de aanbeveling over, klik dan op **Accepteren**. De zaak gaat naar de status die bij de sanctie hoort. Wijk je af, klik dan op **Override**, kies de andere sanctie en voeg een motivering toe. Die is verplicht, want een afwijking moet je in beroep kunnen verdedigen.

   ![Afwijken met motivering](/screenshots/tutorials/user/08-inspection-checklist-04.png)

5. Het tabblad **Historie** van de zaak legt de inspectie, de aanbeveling en de uiteindelijke sanctie vast (met de motivering als je bent afgeweken). De lijst **LHS-adviezen** in de navigatie verzamelt alle aanbevelingen over alle zaken heen, voor auditrapportages.

   ![Inspectie in de historie van de zaak](/screenshots/tutorials/user/08-inspection-checklist-05.png)

## Controle

Je hebt de inspectie goed doorlopen als het tabblad Historie van de zaak een regel *Inspectie vastgelegd* toont, er in **LHS-adviezen** een regel met een verwijzing naar de zaak staat, en de status van de zaak de aanbevolen sanctie of jouw afwijking weergeeft.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| **Checklist starten** ontbreekt in het menu Acties | Het zaaktype start de LHS-workflow niet. Een beheerder controleert de inrichting van het zaaktype. |
| De assen van de matrix zijn leeg | De LHS-matrix is niet ingericht: zie **Handhavingsstrategie** in de navigatie. |
| **Aanbeveling ophalen** geeft een fout | De matrix heeft gaten voor sommige combinaties van assen. Een beheerder vult de matrix aan, of je legt de waarneming buiten de matrix vast met **Override**. |

## Meer informatie

- [Zaakbeheer](../../Features/case-management.md): hoe de inspectie in de levensloop van de zaak past.
- [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md): de LHS-trigger per zaaktype aanzetten.
