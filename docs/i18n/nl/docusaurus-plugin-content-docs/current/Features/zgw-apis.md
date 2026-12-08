# Naleving van de ZGW API's

Dossiq implementeert de Nederlandse ZGW API's (Zaakgericht Werken). Daardoor werkt Dossiq samen met andere ZGW-systemen (OpenZaak, Dimpact ZAC, XXLLnc Zaken) en slaagt het voor de Newman-testsuite van VNG.

## Geïmplementeerde ZGW API's

| API | Versie | Beschrijving | Status |
|-----|---------|-------------|--------|
| Zaken API (ZRC) | 1.x | Beheer van de levenscyclus van zaken | Geïmplementeerd |
| Catalogi API (ZTC) | 1.x | Catalogus van zaaktypen | Geïmplementeerd |
| Documenten API (DRC) | 1.x | Documentbeheer met upload van bestanden | Geïmplementeerd |
| Besluiten API (BRC) | 1.x | Registratie van besluiten | Geïmplementeerd |
| Autorisaties API (AC) | 1.x | API-clients en autorisatie met JWT | Geïmplementeerd |
| Notificaties API (NRC) | 1.x | Meldingen van gebeurtenissen via webhooks | Geïmplementeerd |

## Autorisaties API (AC)

Beheert de registratie en autorisatie van API-clients (applicaties):
- JWT-tokens aanmaken en valideren
- Toegangscontrole per ZGW API op basis van scopes
- Komt overeen met het Consumer-object en de AuthorizationService van OpenRegister
- Vereist door de OAS-tests van VNG Newman voor alle testruns van de ZGW API's

## Documenten API (DRC)

Volledig documentbeheer met lezen en schrijven van bestanden:
- `enkelvoudiginformatieobject`: metadata van het document plus de inhoud van het bestand
- Upload van bestanden via het veld `inhoud` (base64 of multipart)
- Inhoud van bestanden opgeslagen in het bestandssysteem van Nextcloud
- Gekoppeld aan zaken via `zaakinformatieobject`-resources
- Afdwingen van de levenscyclus van `indicatieGebruiksrecht` bij het sluiten van een zaak

## Notificaties API (NRC)

Gebeurtenissen publiceren via webhooks bij wijzigingen in ZGW-resources:
- Abonnementen op kanalen: `zaken`, `documenten`, `besluiten`, `catalogi`
- Registratie en beheer van abonnementen
- Gebeurtenissen versturen bij aanmaken, bijwerken en verwijderen van ZGW-objecten
- Workflowautomatisering met n8n via webhooktriggers

## Naleving van bedrijfsregels

Naleving van de ZGW-bedrijfsregels van VNG (gevolgd tegen de Newman-testsuite met 353 controles):

| Regel | Beschrijving | Status |
|------|-------------|--------|
| ZRC-007a | `einddatum` zetten bij het aanmaken van de eindstatus | Opgelost |
| ZRC-007b | `indicatieGebruiksrecht` zetten op alle documenten als de zaak sluit | Opgelost |
| ZRC-007q | Controleren dat alle documenten `indicatieGebruiksrecht` hebben vóór de eindstatus | Opgelost |
| ZRC-008c | Scope `zaken.heropenen` controleren voordat een gesloten zaak wordt heropend | Opgelost |
| ZRC-010 | Foutcodes bij validatie van `communicatiekanaal` | Opgelost |
| ZRC-013a | Foutcode als `hoofdzaak` niet gevonden wordt | Opgelost |
| ZRC-015 | Controleren dat `productenOfDiensten` een deelverzameling is | Opgelost |

## Newman-testsuite

Geautomatiseerd testen op ZGW-naleving met de Postman-collecties van VNG:
- **ZGW OAS-tests**: controleren alle 6 ZGW API's tegen hun OpenAPI-specificaties
- **ZGW-bedrijfsregels**: controleren bedrijfslogica, randgevallen en autorisatie
- Newman draait lokaal en in CI via `make test:zgw`
- Configuratie van de testomgeving in `data/newman-environment.json`

## Verwijzingen naar standaarden

- [ZGW API standaard: zaakgrichtwerken.nl](https://zaakgerichtwerken.nl)
- [VNG Realisatie ZGW GitHub](https://github.com/VNG-Realisatie/gemma-zaken)
- [ZRC 1.x OAS](https://vng-realisatie.github.io/gemma-zaken/standaard/zaken/index)
- [DRC 1.x OAS](https://vng-realisatie.github.io/gemma-zaken/standaard/documenten/index)
