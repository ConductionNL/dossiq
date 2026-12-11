---
sidebar_position: 6
title: Termijnen en doorlooptijden volgen op het dashboard
description: "Gebruik de dashboardwidgets (Termijnwaarschuwingen, Herinneringen voor taken, Stilstaande zaken) om te zien wat deze week aandacht nodig heeft."
---

# Termijnen en doorlooptijden volgen op het dashboard

Het dashboard van Dossiq is je termijnradar. Drie widgets doen het meeste werk: *Termijnwaarschuwingen* (zaken die hun wettelijke termijn naderen of voorbij zijn), *Herinneringen voor taken* (taken die over hun uiterste datum gaan) en *Stilstaande zaken* (zaken waarvan de status te lang niet is veranderd).

## Doel

Aan het eind heb je de drie termijnwidgets op het dashboard gelezen, vanuit een widget de onderliggende zaak geopend en de kleuren (groen, oranje, rood) herkend.

## Wat je nodig hebt

- [Dossiq voor het eerst openen](./01-first-launch.md) doorlopen.
- Zaken met een termijn die op hun zaaktype is ingesteld (termijnen zonder ingericht zaaktype worden niet gevolgd).

## Stappen

1. Open het dashboard van Dossiq. De widgets staan over de pagina verdeeld: *Zaken per status*, *Zaken per type*, *Mijn werk*, *Termijnwaarschuwingen*, *Herinneringen voor taken*, *Stilstaande zaken*, *Zakenkaart*.

   ![Widgets op het dashboard](/screenshots/tutorials/user/06-track-deadlines-01.png)

2. Zoek **Termijnwaarschuwingen**. Elke regel is een zaak die haar wettelijke termijn nadert of voorbij is, met een kleur: groen ligt ruim op schema, oranje zit in de waarschuwingsperiode, rood is te laat.

   ![Widget Termijnwaarschuwingen](/screenshots/tutorials/user/06-track-deadlines-02.png)

3. Klik op een regel in **Termijnwaarschuwingen**. De detailweergave van de zaak opent, met de aftelling tot de termijn prominent in de kop.

   ![Zaak vanuit de termijnwidget](/screenshots/tutorials/user/06-track-deadlines-03.png)

4. Kijk terug op het dashboard in **Herinneringen voor taken** naar taken die over hun eigen uiterste datum gaan (los van de termijn van de zaak), en in **Stilstaande zaken** naar zaken waarvan de status langer dan de ingestelde drempel niet verder is gegaan.

   ![Widgets voor taken en stilstaande zaken](/screenshots/tutorials/user/06-track-deadlines-04.png)

## Controle

Het dashboard staat goed als minstens één van de drie termijnwidgets regels toont (of een nette melding *Geen items*, geen laadfout), de kleuren bij de termijnperiodes passen, en een klik op een regel naar de zaak gaat.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| Alle drie de widgets tonen *Widget niet beschikbaar* | Het register is niet gekoppeld. Zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md). |
| Termijnen worden nooit oranje of rood | Het zaaktype heeft geen termijn, of de waarschuwingsdrempels zijn te kort. Pas ze aan onder **Zaaktypen**. |
| Een zaak is te laat maar staat niet in *Termijnwaarschuwingen* | Het termijnveld van het zaaktype is niet gekoppeld aan het zaakschema. Een beheerder controleert de schemakoppeling. |

## Meer informatie

- [Zaakbeheer](../../Features/case-management.md): termijnen in het zaakmodel.
- [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md): doorlooptijden per status instellen.
