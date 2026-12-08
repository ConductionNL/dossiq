# Zaaktypen

Op de pagina Zaaktypen (onder Instellingen) beheren beheerders de definities van zaaktypen en hun configuratie.

![Zaaktypen](/screenshots/case-types.png)

## Overzicht

De pagina bestaat uit een aantal secties:

### Versie-informatie
Toont gegevens over de applicatie:
- **Naam van de applicatie**: Dossiq
- **Versie**: de geïnstalleerde versie
- **Actueel**: geeft aan of de configuratie actueel is
- **Configuratie opnieuw importeren**: knop om de standaardconfiguratie van de zaaktypen opnieuw te importeren
- **Ondersteuning**: contactgegevens voor ondersteuning (support@conduction.nl) en vragen over een SLA (sales@conduction.nl)

### Configuratie
Instellingen voor register en schema's die Dossiq aan OpenRegister koppelen:
- **Register**: het id van het OpenRegister-register voor zaakgegevens.
- **Zaakschema**: schema-id voor zaakobjecten.
- **Statusschema**: schema-id voor statusobjecten.
- **Rolschema**: schema-id voor rolobjecten.
- **Resultaatschema**: schema-id voor resultaatobjecten.
- **Besluitschema**: schema-id voor besluitobjecten.
- **Zaaktypeschema**: schema-id voor definities van zaaktypen.
- **Statustypeschema**: schema-id voor definities van statustypen.

### Zaaktype beheer
Een tabel met alle ingerichte zaaktypen en hun ZGW-eigenschappen (Zaakgericht Werken), zoals catalogus, confidentiality, description, identifier, processingDeadline, title en nog veel meer.

Voorbeelden van zaaktypen:
- **Bezwaar** (BEZWAAR): bezwaarprocedure, vertrouwelijkheid openbaar
- **Vergunning** (VERGUNNING): vergunningaanvraag, vertrouwelijkheid openbaar
- **Melding** (MELDING): melding openbare ruimte, geheim
- **Vergunning aanvraag** (VRG-001): aanvraag omgevingsvergunning

### ZGW-API-koppeling
Configuratie van de koppeling tussen Engelse OpenRegister-velden en Nederlandse velden van de ZGW API. Ondersteunde resources: zaak, zaaktype, status, statustype, resultaat, resultaattype, rol, roltype, eigenschap, besluit, besluittype, informatieobjecttype. Je kunt elke koppeling bewerken of terugzetten naar de standaard.
