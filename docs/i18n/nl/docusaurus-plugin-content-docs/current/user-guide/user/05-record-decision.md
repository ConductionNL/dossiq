---
sidebar_position: 5
title: Een advies of besluit vastleggen op een zaak
description: Leg een advies of een formeel besluit vast op een zaak, met uitkomst en motivering.
---

# Een advies of besluit vastleggen op een zaak

Een besluit is de formele uitkomst van een zaak: verleend, geweigerd, gedeeltelijk verleend of ingetrokken. Een advies is de niet-bindende aanbeveling die er vaak aan voorafgaat. Beide zijn volwaardige objecten in Dossiq en hebben elk een eigen lijst.

## Doel

Aan het eind heb je een advies aan een zaak toegevoegd, een formeel besluit vastgelegd met een uitkomst (resultaat) en motivering, en beide teruggezien in de detailweergave van de zaak.

## Wat je nodig hebt

- [Een zaak openen en lezen](./03-view-case.md) doorlopen.
- Een zaak met een status waarin een advies of besluit mag (de inrichting van het zaaktype bepaalt dit).
- De schema's voor Advies en Besluit gekoppeld aan het register (zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md)).

## Stappen

1. Open de detailweergave van de zaak. Kies in de zijbalk (of in het menu **Acties** in de kop) **Advies toevoegen**. Er opent een dialoog met de velden *Adviseur*, *Datum*, *Aanbeveling* en *Motivering*.

   ![Dialoog Advies toevoegen](/screenshots/tutorials/user/05-record-decision-01.png)

2. Vul de velden van het advies in en klik op **Opslaan**. Het advies staat nu in de lijst **Advies** van de zaak en in de losse weergave **Advies** in de navigatie.

   ![Advies opgeslagen](/screenshots/tutorials/user/05-record-decision-02.png)

3. Klik terug in de kop van de zaak op **Besluit vastleggen** (of kies *Beslissing* in het menu Acties). De dialoog voor het besluit opent met *Uitkomst* (resultaat), *Motivering*, *Besluitdatum* en *Besluitvormer*.

   ![Dialoog voor het besluit](/screenshots/tutorials/user/05-record-decision-03.png)

4. Kies de uitkomst: meestal *Verleend*, *Geweigerd*, *Gedeeltelijk verleend* of *Ingetrokken*. De rol van besluitvormer wordt ingevuld uit de betrokkenen bij de zaak. Pas hem aan als dat nodig is. Klik op **Opslaan**.

   ![Uitkomst van het besluit](/screenshots/tutorials/user/05-record-decision-04.png)

5. De kop toont nu de uitkomst van het besluit naast de status. De zaak gaat meestal naar een eindstatus (bijvoorbeeld *Afgerond*), en het tabblad Historie toont zowel het advies als het besluit.

   ![Besluit vastgelegd in de kop](/screenshots/tutorials/user/05-record-decision-05.png)

## Controle

Je hebt het besluit goed vastgelegd als de kop van de zaak het nieuwe uitkomstlabel toont, het tabblad Historie *Besluit vastgelegd* met de uitkomst en motivering toont, en de losse lijst **Beslissingen op bezwaar** (of **Besluiten**) de nieuwe regel bevat.

## Veelvoorkomende problemen

| Wat je ziet | Oplossing |
|---|---|
| **Advies toevoegen** of **Besluit vastleggen** ontbreekt in het menu Acties | De huidige status staat het niet toe. Zet de zaak eerst in een status voor advies of besluit (zie [Een zaak door het proces leiden](./04-advance-case.md)). |
| De dialoog opent, maar de velden zijn leeg of niet gekoppeld | Het schema voor Advies of Besluit is niet gekoppeld. Importeer de registerconfiguratie opnieuw (zie [Dossiq-instellingen beheren](../admin/03-admin-settings.md)). |
| De keuzelijst Uitkomst is leeg | Het schema Resultaat heeft geen startwaarden. Een beheerder vult ze in via het schema **Resultaat** in OpenRegister. |

## Meer informatie

- [Besluitvorming](../../Features/besluitvorming-workflow.md): het patroon van advies naar besluit.
- [Zaaktypen en processen inrichten](../admin/01-configure-case-types.md): bepalen wanneer een advies of besluit mag.
