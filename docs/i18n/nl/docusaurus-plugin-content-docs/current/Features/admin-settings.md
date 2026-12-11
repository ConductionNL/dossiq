# Beheerinstellingen (Configuratie)

De pagina Configuratie (onder Instellingen) is het centrale beheerpaneel van Dossiq.

![Beheerinstellingen](/screenshots/admin-settings.png)

## Overzicht

De pagina Configuratie toont:

### Versie-informatie
- Naam en versie van de applicatie
- Aanduiding of er een update is
- Knop Configuratie opnieuw importeren om terug te gaan naar de standaardwaarden

### Applicatie-informatie
- **Naam van de applicatie**: Dossiq
- **Versie**: toont de geïnstalleerde versie

### Ondersteuning
- E-mail voor ondersteuning: support@conduction.nl
- Vragen over SLA's: sales@conduction.nl

## Schemaconfiguratie

In het configuratiegedeelte koppelen beheerders Dossiq aan OpenRegister-schema's. Zie de documentatie over [Zaaktypen](case-types.md) voor de volledige lijst van in te stellen schemakoppelingen.

## ZGW-API-koppeling

![ZGW-API-koppeling](/screenshots/zaaktype-configuratie.png)

De instellingenpagina bevat de configuratie van de ZGW-API-koppeling (Zaakgericht Werken). Die koppelt Engelstalige propertynamen in OpenRegister aan hun Nederlandse tegenhangers in de ZGW-API. Zo blijft Dossiq compatibel met de ZGW-standaard van de overheid voor zaakgericht werken.

Elk ZGW-resourcetype (zaak, zaaktype, status enzovoort) stel je apart in met eigen veldkoppelingen.
