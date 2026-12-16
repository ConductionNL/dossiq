# Zaaktypeconfiguratie

De zaaktypeconfiguratie is onderdeel van de instellingen. Je beheert er zaaktypen volgens de ZGW-standaard.

![Zaaktypeconfiguratie](/screenshots/zaaktype-configuratie.png)

## Overzicht

Deze functie beheert de koppeling tussen de interne zaaktypedefinities van Dossiq en de Nederlandse ZGW-standaard (Zaakgericht Werken). Je vindt haar op de instellingenpagina **Zaaktypen**.

## Koppeling van ZGW-resources

De configuratie ondersteunt koppelingen voor de volgende ZGW-resourcetypen:

| Resource | Omschrijving |
|----------|-------------|
| zaak | Zaakinstantie |
| zaaktype | Definitie van een zaaktype |
| status | Statusinstantie van een zaak |
| statustype | Definitie van een statustype |
| resultaat | Resultaatinstantie van een zaak |
| resultaattype | Definitie van een resultaattype |
| rol | Toewijzing van een rol |
| roltype | Definitie van een roltype |
| eigenschap | Eigen eigenschap |
| besluit | Besluitinstantie |
| besluittype | Definitie van een besluittype |
| informatieobjecttype | Definitie van een documenttype |

Elke koppeling heeft:
- **Status**: aanduiding **Ingeschakeld**/**Uitgeschakeld**
- **Bewerken**: opent de editor voor de veldkoppeling
- **Opnieuw instellen**: zet de standaardkoppeling terug

## Doel

Met de ZGW-API-koppeling kan Dossiq zijn gegevens aanbieden via ZGW-compatibele API-endpoints. Zo werkt Dossiq samen met andere Nederlandse overheidssystemen die de ZGW-standaard volgen (zoals OpenZaak, Dimpact ZAC en XXLLnc Zaken).
