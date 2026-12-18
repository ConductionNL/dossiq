# Ondersteuning voor StUF

De functie StUF-ondersteuning maakt Dossiq compatibel met StUF (Standaard Uitwisseling Formaat), de oudere Nederlandse overheidsstandaard voor gegevensuitwisseling.

## Overzicht

StUF is een standaard op basis van SOAP/XML. Nederlandse overheidssystemen gebruikten die lange tijd om gegevens uit te wisselen. StUF wordt uitgefaseerd ten gunste van API's op basis van REST, maar veel oudere systemen gebruiken het nog.

## Geplande functies

- **StUF-ZKN**: ondersteuning voor het berichtformaat StUF Zaken (zaakgericht werken).
- **StUF-BG**: ondersteuning voor het berichtformaat StUF Basisgegevens.
- **Berichtvertaling**: vertaal tussen StUF-XML-berichten en de JSON-objecten van OpenRegister.
- **Endpoints beschikbaar stellen**: bied StUF-SOAP-endpoints aan voor koppelingen met oudere systemen.
- **Berichten loggen**: log alle StUF-berichten voor audit en foutopsporing.
- **Foutafhandeling**: correcte StUF-foutantwoorden (Fo/Fout-berichten).
- **Asynchrone verwerking**: ondersteuning voor asynchrone StUF-berichtpatronen.

## Migratiepad

StUF-ondersteuning is bedoeld als overbruggingstechniek. Organisaties kunnen zo oudere systemen koppelen terwijl ze overstappen op de moderne ZGW-API's. De functie ZGW-API-mapping is het koppelpad voor de toekomst.

## Status

Deze functie is beschreven in de spec op `openspec/specs/stuf-support/spec.md` en staat gepland voor een latere versie.
