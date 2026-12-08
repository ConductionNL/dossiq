---
title: ZGW API's
sidebar_position: 4
---

# ZGW API's

Andere zaaksystemen kunnen je zaken in Dossiq lezen en schrijven via de landelijke standaard voor zaakgericht werken. Die standaard is de set API's voor Zaakgericht Werken (ZGW) van VNG Realisatie. Een systeem dat ZGW spreekt, heeft geen eigen koppeling met Dossiq nodig.

## Wat het je oplevert

Dossiq treedt op als ZGW-aanbieder. Het biedt deze API's:

| API | Wat een ander systeem ermee doet |
| --- | --- |
| Zaken API | Leest en wijzigt zaken en hun statussen. |
| Catalogi API | Leest je zaaktypen. |
| Documenten API | Leest en uploadt zaakdocumenten, inclusief het bestand zelf. |
| Besluiten API | Leest en registreert besluiten. |
| Autorisaties API | Registreert een API-client en zijn scopes. |
| Notificaties API | Abonneert zich op wijzigingen, zoals een nieuwe zaak. |

Dossiq bewaart zijn gegevens met Engelse veldnamen in OpenRegister. De ZGW API's gebruiken Nederlandse namen, zoals `zaak` en `uiterlijkeEinddatumAfdoening`. Een koppeltabel vertaalt tussen die twee, in beide richtingen. Zo houd je één set gegevens, en ziet een extern systeem de standaard.

Dossiq publiceert de OpenAPI-beschrijving van elke API. Een ontwikkelaar vindt de lijst op `/apps/dossiq/api/zgw/openapi`.

Dossiq wordt getest met de testcollecties van VNG voor deze API's.

## Wat het nodig heeft

**In Dossiq:** een register en een zaakschema. Stel ze in onder **Systeem**, onderdeel **Configuratie**. De koppeltabellen worden met de app meegeleverd.

Wil je een koppeltabel wijzigen? Open de beheerinstellingen, tabblad **Geavanceerd**, onderdeel **Koppeling ZGW API**. Daar zie je elke koppeling tussen velden van Dossiq en velden van ZGW. Je kunt een koppeling bewerken of terugzetten naar de meegeleverde versie.

**Aan de andere kant:** een API-client die via de Autorisaties API is geregistreerd. Elke client krijgt alleen de scopes die jij hem geeft.

## Als het ontbreekt

Zonder register of zaakschema toont de regel ZGW op de pagina Koppelingen wat er ontbreekt. De API's hebben dan geen zaken om te leveren.

Een client zonder de juiste scope wordt geweigerd. Een afgesloten zaak heropenen vraagt bijvoorbeeld een eigen scope.

## Lees verder

- [Voldoen aan de ZGW API's](../Features/zgw-apis.md)
- [OpenRegister](openregister.md)
- [StUF-ZKN](stuf-zkn.md), voor oudere systemen die geen ZGW spreken
