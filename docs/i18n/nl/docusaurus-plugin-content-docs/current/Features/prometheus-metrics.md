# Prometheus-metrics

De functie Prometheus-metrics stelt operationele metrics beschikbaar om Dossiq in productie te monitoren.

## Overzicht

Voor enterprise-installaties kan Dossiq metrics in Prometheus-formaat beschikbaar stellen. Zo koppel je het aan standaard monitoringstacks (Prometheus + Grafana).

## Geplande metrics

- **Aantallen zaken**: totaal aantal zaken per status, type en leeftijd.
- **Doorlooptijden**: gemiddelde doorlooptijd en percentielen per zaaktype.
- **Naleving van termijnen**: percentage zaken dat binnen de termijn is afgehandeld.
- **Wachtrijlengte**: aantal niet-toegewezen zaken in de werkvoorraad.
- **Gebruikersactiviteit**: actieve behandelaars en hun huidige werklast.
- **Responstijden van de API**: latentie van API-eindpunten.
- **Foutpercentages**: foutpercentages en soorten fouten van de API.
- **Opslaggebruik**: gebruikte opslag voor documenten.

## Integratie

- Standaard `/metrics`-eindpunt waar Prometheus de gegevens ophaalt.
- Sjablonen voor Grafana-dashboards met veelgebruikte monitoringweergaven.
- Alertregels om de naleving van de SLA te bewaken.

## Status

Deze functie is beschreven in de spec `openspec/specs/prometheus-metrics/spec.md` en staat gepland voor later.
