# Integratie met OpenRegister

De integratie met OpenRegister is de basis van de datalaag van Dossiq. Alle gegevens voor zaakbehandeling staan in het flexibele register-, schema- en objectmodel van OpenRegister.

## Overzicht

Dossiq gebruikt OpenRegister als databackend en houdt geen eigen databasetabellen bij. Dat geeft flexibiliteit, controleerbaarheid en uitwisselbaarheid met andere applicaties die op OpenRegister draaien.

## Architectuur

- **Register**: één OpenRegister-register bevat alle gegevens van Dossiq.
- **Schema's**: aparte schema's leggen de structuur vast voor zaken, taken, rollen, besluiten, resultaten, zaaktypen en statustypen.
- **Objecten**: losse zaken, taken en andere entiteiten worden opgeslagen als OpenRegister-objecten.

## Configuratie

Je stelt de integratie in op de pagina Instellingen > Configuratie:
- Register-ID
- Schema-ID's per entiteitstype (zaak, taak, status, rol, resultaat, besluit, zaaktype, statustype)

## Functies

- **CRUD-bewerkingen**: volledig aanmaken, lezen, bijwerken en verwijderen voor alle entiteitstypen.
- **Audittrail**: OpenRegister legt alle wijzigingen automatisch vast.
- **Bijlagen**: zaakdocumenten staan in Nextcloud Files en OpenRegister-objecten verwijzen ernaar.
- **Zoeken**: zoek in de volledige tekst van zaakgegevens via de zoekfuncties van OpenRegister.
- **Validatie**: validatie op basis van het schema bewaakt de juistheid van de gegevens.
- **API-toegang**: alle gegevens zijn bereikbaar via de REST-API en het MCP-protocol van OpenRegister.

## Status

Deze functie is gebouwd en is in gebruik als de centrale datalaag van Dossiq.
