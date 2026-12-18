# Adviesaanvragen beheren (adviesaanvraag)

Gestructureerde adviesaanvragen tussen afdelingen (adviesaanvraag) als volwaardig object in Dossiq. Dit volgt het wettelijk kader van Awb-artikelen 3:5-3:9.

## Overzicht

Een adviesaanvraag is een minizaak die aan een hoofdzaak hangt. Ze heeft een eigen levenscyclus, toegewezen deelnemers, documenten, uiterste data en een formele reactie. Zo vervangen gevolgde, controleerbare afspraken tussen afdelingen de informele adviesverzoeken per e-mail.

## Gegevensmodel

| Schema | Doel |
|---|---|
| `consultation` | Het object voor de adviesaanvraag (`ADV-{year}-{seq}`) |
| `adviceResponse` | Gestructureerde adviesreactie met een formele conclusie |
| `advisoryBody` | Register van afdelingen en externe adviesorganen |

## Levenscyclus van een adviesaanvraag

```
open → ontvangen → in_behandeling → advies_uitgebracht → afgesloten
                                    ↘
                              ingetrokken (side branch)
```

## API-endpoints

### Met authenticatie

| Methode | URL | Beschrijving |
|---|---|---|
| GET | `/api/consultations/case/{caseId}` | Adviesaanvragen van een zaak tonen |
| POST | `/api/consultations` | Adviesaanvraag aanmaken |
| GET | `/api/consultations/{id}` | Eén adviesaanvraag ophalen |
| DELETE | `/api/consultations/{id}` | Adviesaanvraag verwijderen |
| POST | `/api/consultations/{id}/status` | Status bijwerken |
| POST | `/api/consultations/{id}/response` | Adviesreactie indienen |
| POST | `/api/consultations/{id}/extension` | Verlenging aanvragen |
| POST | `/api/consultations/{id}/extension/approve` | Verlenging goedkeuren |
| GET | `/api/consultations/overdue` | Te late adviesaanvragen tonen |
| GET | `/api/advisory-bodies` | Adviesorganen tonen |
| GET | `/api/advisory-bodies/search?q={q}` | Zoeken op specialisatie |

### Een orgaan buiten de organisatie om advies vragen

| Methode | URL | Beschrijving |
|---|---|---|
| POST | `/api/consultations/{id}/external-link` | Het adviesorgaan uitnodigen via een toegangslink op de zaak |
| POST | `/api/consultations/{id}/advice` | Het commentaar dat zij schreven ophalen als reactie |

Het orgaan heeft geen account. Het krijgt een toegangslink van OpenRegister op de zaak
(openregister#3817). Die link geeft lezen en commentaar geven, en verloopt op de
uiterste datum van de adviesaanvraag. Het advies is een commentaar dat via de link is geschreven. Het staat in
de audittrail als `link:<uuid>`. De handler haalt dat commentaar op en benoemt
welke van de vier vastgelegde uitkomsten erin staat.

De tokenpagina die hierdoor is vervangen, kon nooit worden geopend: niets maakte het token
aan dat ze las. Ze is verwijderd door `case-sharing-mints-access-links`.

## n8n-workflows

Drie n8n-workflows ondersteunen deze functie:

1. **Deadline Monitor**: dagelijkse cron. Stuurt een waarschuwing op T-5 en een escalatie bij overschrijding op T+0.
2. **External Body Email Fanout**: start bij het aanmaken van een adviesaanvraag. Stuurt externe organen een beveiligde link om te reageren.
3. **Bottleneck Detection**: wekelijkse cron. Waarschuwt coördinatoren als meer dan 20% van de aanvragen bij een orgaan te laat is.

Webhookcontract voor de e-mailfanout (Dossiq roept dit aan bij het aanmaken van een adviesaanvraag voor een extern orgaan):

```json
{
  "consultationId": "uuid",
  "consultationNumber": "ADV-2026-0015",
  "onderwerp": "Brandveiligheidsadvies",
  "vraagstelling": "Is het gebouw brandveilig?",
  "uiterlijkeReactiedatum": "2026-07-01",
  "secureResponseUrl": "https://gemeente.nl/index.php/apps/openregister/link/{anchor}",
  "advisoryBodyEmail": "ggd@regioutrecht.nl"
}
```

## Beveiliging

- De link is van OpenRegister, niet van Dossiq: OpenRegister beheert het adres, de vervaldatum, het optionele wachtwoord en het intrekken
- Lezen is altijd toegestaan. Commentaar geven mag alleen als de link dat zegt, en een niet opgegeven recht geeft 403
- Onbekend, ingetrokken, uitgeschakeld en verlopen geven allemaal dezelfde 404, zodat een houder niets uit het antwoord leert
- Elk gebruik komt in de audittrail met de link als actor, dus vier keer dezelfde link gebruiken geeft vier regels met die link
- Scheiding per document: geraadpleegde partijen zien alleen documenten die expliciet aan hun adviesaanvraag zijn gekoppeld

## Verplichte poorten

`ConsultationService::getBlockingConsultations(zaakId)` geeft verplichte adviesaanvragen terug die nog niet in `advies_uitgebracht` of `afgesloten` staan. De MilestoneController gebruikt dit om de voortgang van de zaak te blokkeren:

> "Verplicht advies '`{subject}`' is nog niet ontvangen"

## Bestaande functies

- **Beheer van de adviesperiode**: leg begin- en einddatum van de adviesperiode vast.
- **Registratie van belanghebbenden**: volg wie input heeft gegeven.
- **Reacties verzamelen**: verzamel reacties en deel ze in.
- **Reacties verwerken**: beoordeel en beantwoord elke inzending.
- **Nota van beantwoording**: genereer de formele "nota van beantwoording".
- **Publicatie**: publiceer documenten en uitkomsten van de adviesronde.
- **Tijdlijn bewaken**: zorg dat je je houdt aan de wettelijke termijnen voor inspraak.
- **Melding**: breng belanghebbenden op de hoogte van uitkomsten en besluiten.

## Wettelijke context

Verschillende Nederlandse wetten verplichten tot inspraak, onder meer:
- Wet ruimtelijke ordening
- Omgevingswet
- Algemene wet bestuursrecht

## Status

Deze functie staat beschreven in de spec op `openspec/specs/consultation-management/spec.md` en is gepland voor een latere implementatie.
