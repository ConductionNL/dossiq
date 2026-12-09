# Mijn werk

De weergave Mijn werk toont alle zaken en taken die aan de ingelogde gebruiker zijn toegewezen. Zo heb je een persoonlijke werkvoorraad.

![Mijn werk](/screenshots/my-work.png)

## Overzicht

De kop van de pagina toont het totale aantal items (bijvoorbeeld "Mijn werk (15)"). Er zijn drie filtertabbladen:

- **Alles (15)**: toont zaken en taken samen.
- **Zaken (15)**: toont alleen zaken.
- **Taken (0)**: toont alleen taken.

Met het vinkje **Afgeronde tonen** zet je afgeronde items aan of uit.

## Werkitems

Elk item in de lijst toont:
- **Typelabel**: het label "ZAAK" of "TAAK".
- **Titel**: de naam van de zaak of taak (bijvoorbeeld "Test Case 4").
- **Identificatie**: het zaaknummer (bijvoorbeeld #ZAAK-TEST-004).
- **Resterende dagen**: de tijd tot de behandeltermijn, met waarschuwingstekens (uitroepteken) bij items die aandacht nodig hebben.

Items staan gegroepeerd onder de sectiekop **AANKOMEND**, met een aantal.

## Interactie

Klik je op een zaak, dan ga je naar de detailweergave van de zaak op `/apps/dossiq/cases/{uuid}`. Klik je op een taak, dan zou je naar de detailweergave van de taak gaan.

## Gegevensbron

De items in Mijn werk worden opgehaald op basis van de toewijzingen van de huidige gebruiker. De weergave vraagt OpenRegister om de zaken en taken waarvan de ingelogde gebruiker de toegewezen behandelaar is.
