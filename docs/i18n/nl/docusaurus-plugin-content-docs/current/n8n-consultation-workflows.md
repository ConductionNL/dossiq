# n8n-workflows voor adviesaanvragen

> Hoort bij `openspec/changes/consultation-management/specs/consultation-management/spec.md`.
> Drie workflows staan onder `n8n/` en dekken de verplichtingen rond adviesrecht uit Awb 3:5-3:9: termijnbewaking, e-mail naar externe adviesinstanties en meldingen van knelpunten aan coördinatoren.

Drie n8n-workflows automatiseren het levenscyclusbeheer van adviesaanvragen (`consultation`-objecten). Deze pagina beschrijft de webhookcontracten, triggers en verwachte effecten, zodat beheerders de workflows kunnen installeren, monitoren en aanpassen.

## Overzicht

| Workflow | Trigger | Frequentie | Doel |
|----------|---------|------------|------|
| `consultation-deadline-monitor` | Schedule | dagelijks 07:00 Europe/Amsterdam | T-5 waarschuwingen en escalaties bij overschrijding |
| `consultation-email-fanout` | Webhook van Dossiq | direct bij aanmaken | externe adviesinstantie informeren met een beveiligde link |
| `consultation-bottleneck-detection` | Schedule | dagelijks 08:00 Europe/Amsterdam | knelpuntmelding wanneer het aandeel te late adviezen > 20 % is |

Alle workflows authenticeren bij Dossiq met HTTP Basic auth (de n8n-credential moet worden aangemaakt als type "HTTP Basic Auth" en vanuit elke HTTP-requestnode worden gekoppeld). De header `OCS-APIRequest: true` wordt meegestuurd, zodat Nextcloud JSON accepteert zonder door te sturen naar de webinlog. Inkomende webhooks van Dossiq zijn beveiligd met een HMAC-SHA256-handtekening in `X-Procest-Signature`.

## 1. `consultation-deadline-monitor.json`

Cronjob die dagelijks alle `consultation`-objecten met status `open`, `uitgevraagd`, `ontvangen` of `in_behandeling` doorloopt.

### Stappen

1. **Schedule trigger**: `n8n-nodes-base.scheduleTrigger`, dagelijks om 07:00 (interval van 24 uur).
2. **GET** `/api/consultations?deadlineWithin=P5D&status=uitgevraagd,in_behandeling`: adviesaanvragen waarvan de `uiterlijkeReactiedatum` in de komende 5 dagen valt.
3. **GET** `/api/consultations/overdue`: adviesaanvragen waarvan de termijn verstreken is (delegeert naar `ConsultationService::getOverdueConsultations`).
4. **Splitst** op basis van `uiterlijkeReactiedatum`:
    - `today + 5d == uiterlijkeReactiedatum` → T-5 waarschuwing.
    - `today > uiterlijkeReactiedatum` → escalatie wegens overschrijding.
5. **POST** `/api/notifications/send` per adviesaanvraag met `template: consultation-deadline-warning` (priority `warning`) of `consultation-deadline-overdue` (priority `overdue`).
6. Markeer `consultation.lastWarningAt` bij T-5 en `consultation.escalatedAt` bij overschrijding, zodat Dossiq dezelfde dag niet dubbel waarschuwt.

### Bepalen van de ontvangers

- **Interne instanties** → Nextcloud-groep, bepaald via `adviesinstantieId`.
- **Externe instanties** → het geconfigureerde e-mailadres wordt aan de kant van Dossiq door de NotificationService verstuurd (n8n zet alleen het notificatieverzoek in de wachtrij).

### Notificatiecontract van Dossiq: `/api/consultations/{id}/notify`

| Veld | Type | Verplicht | Beschrijving |
|------|------|-----------|--------------|
| `event` | enum | ja | `deadline_warning`, `deadline_overdue`, `extension_requested`, `extension_approved`, `acknowledged`, `advice_submitted` |
| `channel` | csv | ja | combinatie van `email`, `nextcloud_notification`, `slack` |
| `recipients` | array | ja | rollen die berichten ontvangen |
| `reason` | string | nee | optionele context die in de notificatie wordt opgenomen |

Response: `204 No Content` bij succes; `404` als de adviesaanvraag niet bestaat; `409` als de notificatie voor dezelfde dag al verstuurd was (idempotent).

## 2. `consultation-email-fanout.json`

Wordt direct aangeroepen door Dossiq wanneer een adviesaanvraag wordt aangemaakt voor een **externe** adviesinstantie (zonder Nextcloud-account).

### Stappen

1. **Webhook trigger**: `POST /webhook/dossiq/consultation-created`, gestart door `ConsultationService::createConsultation` wanneer de gevonden adviesinstantie `type === 'external'` heeft.
2. Verifieer `X-Procest-Signature` met de gedeelde HMAC-sleutel.
3. Bouw een e-mail op uit het template `external-consultation.mjml`.
4. **POST** naar de SMTP-node met:
    - Onderwerp: `Adviesaanvraag {{consultationNummer}} - {{onderwerp}}`.
    - Body: vraagstelling, termijn (datumformaat `d MMMM yyyy`) en een **beveiligde reactielink** `{{responseUrl}}`.
    - Bijlagen: alle documenten met `attachments[].visibilityExternal == true`.
5. Verstuur de mail en log de message-id terug naar Dossiq via **POST** `/api/consultations/{id}/audit` met `event: external-email-sent` (audit trail volgens de BIO).

### Inkomende payload van Dossiq

```json
{
  "consultationId": "<uuid>",
  "consultationNummer": "ADV-2026-0001",
  "caseId": "<uuid>",
  "caseTitle": "Omgevingsvergunning Dorpsstraat 12",
  "adviesinstantie": {
    "id": "<uuid>",
    "naam": "GGD Regio Utrecht",
    "email": "advies@ggdru.nl",
    "type": "external"
  },
  "onderwerp": "Adviesaanvraag milieu",
  "vraag": "...",
  "uiterlijkeReactiedatum": "2026-07-08",
  "responseToken": "<plaintext-256-bit>",
  "responseUrl": "https://example.gemeente.nl/index.php/apps/dossiq/external/consultations/<token>",
  "attachments": [
    { "documentUuid": "<uuid>", "fileName": "tekening.pdf", "visibilityExternal": true }
  ]
}
```

### Beveiliging

- Dossiq levert de `responseToken` EENMALIG aan (opgeslagen als SHA-256-hash); de workflow logt de token in platte tekst NERGENS.
- De webhook zelf is aan de kant van n8n niet geauthenticeerd, maar de validatienode weigert payloads zonder `responseToken`/`responseUrl`, zodat een kwaadwillende aanroeper geen lege e-mail kan laten versturen.
- De token verloopt zodra `consultation.status == afgesloten` of na 90 dagen, wat het eerst komt.
- Endpoint `POST /consultation/respond/{token}` accepteert `adviceDocument` (multipart) + `adviceOutcome` (`positief|voorwaarden|negatief`) + `notes` en zet de status op `advies_uitgebracht`.

## 3. `consultation-bottleneck-detection.json`

Cronjob die dagelijks per `adviesinstantie` het aandeel te late adviezen over de laatste 30 dagen berekent en bij > 20 % een notificatie naar de coördinatoren verstuurt.

### Stappen

1. **Schedule trigger**: `n8n-nodes-base.scheduleTrigger`, dagelijks om 08:00 (interval van 24 uur).
2. **GET** `/api/consultations/bottlenecks` ⇒ `{threshold, windowDays, bodies: [{adviceAuthority, total, late, lateShare, flagged}]}` over de laatste 30 dagen. Dossiq berekent het aandeel te late adviezen en de markering ten opzichte van de drempel die in Adviseringsbeheer is ingesteld (`consultation_bottleneck_threshold`, standaard 0.2).
3. **Regel**: voor elke instantie met `flagged: true` krijgen de coördinatoren een melding.
4. **Uitvoer.** Eén `POST /api/notifications/send` per betrokken instantie met `recipientGroup: consultation-coordinators` en een gelokaliseerd bericht in de vorm: `"Welstandscommissie: 8 verlopen adviezen, gemiddelde doorlooptijd gestegen naar 25 dagen"`.

### Contract van het knelpuntendpoint

`GET /api/consultations/bottlenecks` (beheerders, `dossiq-coordinators`, het serviceaccount voor achtergrondtaken)

```json
{
  "threshold": 0.2,
  "windowDays": 30,
  "bodies": [
    { "adviceAuthority": "Welstandscommissie", "total": 12, "late": 4, "lateShare": 0.3333, "flagged": true }
  ]
}
```

## Configuratie

| Omgevingsvariabele | Doel | Standaard |
| --- | --- | --- |
| `DOSSIQ_BASE_URL` | Basis-URL van de Nextcloud-instantie met Dossiq | `http://nextcloud` |
| `DOSSIQ_FROM_EMAIL` | Afzenderadres voor uitgaande mail | `consultations@gemeente.nl` |

Het serviceaccount achter de HTTP Basic-credential heeft het volgende nodig:

- Het moet het **serviceaccount voor achtergrondtaken** van Dossiq zijn (Beheerinstellingen, Systeem, Serviceaccount voor achtergrondtaken): het geconfigureerde account, lid van `dossiq-background-service`. Als dat account ziet het elke adviesaanvraag op `/api/consultations/due-soon` en `/api/consultations/overdue` en mag het `/api/consultations/bottlenecks` lezen. Elk ander account ziet alleen aanvragen op zaken die het mag lezen, en krijgt het knelpuntenrapport niet, tenzij het een beheerder of coördinator is.
- Schrijfrechten op `/api/consultations/{id}/audit`.
- Schrijfrechten op `/api/notifications/send`.

## Installatie

1. Importeer de drie JSON-bestanden uit `n8n/` in n8n (Workflows → Import from File).
2. Maak een credential **HTTP Basic Auth** met het serviceaccount voor achtergrondtaken van Dossiq (een app-wachtwoord van dat account) en koppel die aan alle Dossiq-HTTP-nodes.
3. Maak een credential **SMTP** met de uitgaande mailserver van de gemeente (TLS, poort 587).
4. Stel de tijdzone in op `Europe/Amsterdam` (n8n → Settings → Timezone).
5. Activeer de workflows. De cronjobs draaien vanaf het eerstvolgende geplande tijdstip.

## Monitoring

- **Executions**: controleer in n8n → Executions of er mislukte runs zijn. Stuur een Slack-melding bij ≥ 1 mislukte run per dag.
- **Dossiq-dashboard**: onder **Beheer → Dossiq → Integraties → n8n** verschijnt het tijdstip van de laatste geslaagde uitvoering van elke workflow.
- **Audit trail**: elke notificatie schrijft een event in `consultation.auditTrail`. Coördinatoren zien via het tabblad "Audit" in het zaakdetail welke n8n-acties hebben gelopen.

## Lokaal controleren

1. **Termijnmonitor.** Maak twee adviesaanvragen aan met `uiterlijkeReactiedatum` `today + 2 days` en `today - 1 day`. Start de workflow en controleer dat er twee notificaties (één waarschuwing, één overschrijding) in het runlog van n8n verschijnen.
2. **E-mail naar externe instantie.** POST een stub-payload (met een dummy-`responseToken`) naar de webhook-URL en controleer dat er één uitgaande e-mail en één auditlogregel ontstaan.
3. **Knelpuntdetectie.** Maak een adviesinstantie aan met 10 adviesaanvragen, waarvan er 3 in de laatste 30 dagen te laat zijn. Start de workflow en controleer dat er één notificatie naar de coördinatoren is met `overdueRatePct: 30`.

## Probleemoplossing

| Symptoom | Oorzaak | Oplossing |
|----------|---------|-----------|
| Geen mail verstuurd naar externe instantie | SMTP-credential ontbreekt of relay-IP geblokkeerd | Test de SMTP-credential in n8n; voeg het egress-IP van n8n toe aan de SPF/relay van de gemeente. |
| Dubbele T-5 waarschuwingen | `lastWarningAt` is leeg of niet teruggeschreven | Controleer dat de `notify`-POST status 204 teruggeeft; werk het object alleen bij in Dossiq, niet in n8n. |
| Knelpuntmelding blijft uit | `/api/consultations/bottlenecks` geeft `403` | De credential is niet die van het serviceaccount voor achtergrondtaken, of dat account zit niet meer in `dossiq-background-service`. |
| Beveiligde reactielink werkt niet | Token verlopen of adviesaanvraag afgesloten | De coördinator opent de adviesaanvraag en kiest **Token regenereren**; daarna stuurt Dossiq een nieuwe e-mail. |
