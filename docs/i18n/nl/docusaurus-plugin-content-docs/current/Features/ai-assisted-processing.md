# AI-ondersteunde verwerking

De functie AI-ondersteunde verwerking zet grote taalmodellen en AI-diensten in. Zo helpen ze zaakbehandelaars bij het analyseren van zaken, het verwerken van documenten en het nemen van besluiten.

## Overzicht

AI-ondersteunde verwerking koppelt aan de AI-infrastructuur van Nextcloud (ExApps zoals Ollama en OpenWebUI). Zo krijg je slimme hulp tijdens het behandelen van een zaak.

## Geplande functies

- **Documenten samenvatten**: vat lange documenten bij een zaak automatisch samen.
- **Classificatie**: deel binnenkomende zaken automatisch in op type, op basis van de inhoud.
- **Anonimiseren**: verwijder persoonsgegevens uit documenten voor Woo-publicatie met Presidio.
- **Voorgestelde antwoorden**: maak conceptantwoorden op basis van de inhoud van de zaak en sjablonen.
- **Vergelijkbare zaken vinden**: vind eerdere, vergelijkbare zaken als onderbouwing voor een besluit.
- **Risico op termijnoverschrijding**: voorspel welke zaken hun termijn dreigen te overschrijden.
- **Vertalen**: vertaal zaakdocumenten voor communicatie in meerdere talen.
- **Gegevens extraheren**: haal gestructureerde gegevens uit ongestructureerde documenten.

## AI-infrastructuur

Dossiq gebruikt de volgende AI-diensten (beschikbaar via Docker-profielen):
- **Ollama**: lokale uitvoering van LLM's.
- **OpenWebUI**: chatinterface voor werken met AI.
- **Presidio**: herkennen en anonimiseren van persoonsgegevens (PII).
- **TGI**: Text Generation Inference, voor het snel aanbieden van LLM's.

## Status

Deze functie is beschreven in de spec op `openspec/specs/ai-assisted-processing/spec.md` en is in ontwikkeling.
