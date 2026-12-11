# n8n-workflows voor klachtbehandeling

> Hoort bij `openspec/changes/complaint-management/specs/complaint-management/spec.md`.
> Alle drie de workflows staan in de repository onder `n8n/`. Ze worden geïmporteerd in de
> n8n-instantie die met de docker-compose-ontwikkelomgeving wordt meegeleverd.

De klachtenfunctie gebruikt **drie** n8n-workflows. Twee draaien op een schema
(polling van de intake, dagelijkse termijnscan); één wordt door een webhook gestart
(matcher voor bijlagen van inkomende e-mail).

Alle workflows authenticeren bij de REST API van Dossiq met HTTP Basic auth
(de inloggegevens staan in een n8n-credential van het type "HTTP Basic Auth", waarnaar
verwezen wordt als `genericAuthType: httpBasicAuth`). De HTTP-requestnodes gaan uit van een
serviceaccount in de groep `dossiq-system`. Bij elke aanroep wordt `OCS-APIRequest: true`
meegestuurd, zodat het Nextcloud-framework niet doorstuurt naar de inlogpagina.

## 1. `complaint-email-intake.json`

- **Trigger.** `n8n-nodes-base.scheduleTrigger`, elke 5 minuten.
- **Stappen.**
  1. `GET {{DOSSIQ_BASE_URL}}/index.php/apps/dossiq/api/integration/mail/poll` geeft `{messages: [...]}` terug uit de geconfigureerde adapter voor de klachten@-inbox.
  2. Een code-node classificeert elk bericht als NIEUW (geen `KLA-YYYY-NNNN` in het onderwerp) of VERVOLG (onderwerp past op het patroon).
  3. Tak NIEUW: `POST /api/complaints` met `ontvangstkanaal: "email"` en de geparste afzender en inhoud.
  4. Tak VERVOLG: `POST /api/complaints/{klachtNummer}/attachments`.
- **Idempotentie.** Elke nieuwe POST bevat `externalMessageId` (de SMTP Message-ID); de controller ontdubbelt op dit veld.

## 2. `complaint-deadline-monitor.json`

- **Trigger.** `n8n-nodes-base.scheduleTrigger`, elke 24 uur (ingesteld op 06:00).
- **Endpointcontract.** `GET /api/complaints/deadline-alerts?warningDays=5` ⇒
  `{warning: [...], overdue: [...]}` (zie `ComplaintController::deadlineAlerts`).
- **Regels voor de fan-out.**
  - Elke `warning`-regel start een notificatie `complaint-deadline-warning` naar de toegewezen behandelaar (T-5 werkdagen, Awb 9:11).
  - Elke `overdue`-regel start een notificatie `complaint-deadline-overdue` naar de coördinator (wettelijke termijn overschreden).
- **Bepalen van de ontvanger.** De code-node valt terug op de coördinator als er geen behandelaar is toegewezen.
- **Uitgaand.** `POST /api/notifications/send` met `{recipient, template, priority, context}`.

## 3. `complaint-attachment-matcher.json`

- **Trigger.** Webhook op `POST /webhook/dossiq/complaint-attachment-incoming`.
- **Verwachte payload.** `{from, subject, body, messageId, attachments: [...]}`
  (aangeleverd door de mailadapter wanneer een bericht bijlagen heeft).
- **Koppelstrategie** (in deze volgorde):
  1. Regex `KLA-YYYY-NNNN` in het onderwerp → POST naar die klacht.
  2. Het e-mailadres van de afzender komt overeen met `klager.email` op een OPEN klacht
     (`status in [ontvangen, in_behandeling]`) EN de zoekopdracht geeft precies
     één resultaat → POST naar die klacht.
  3. Anders: `POST /api/complaints/intake-review` met
     `reason: "attachment-could-not-be-matched"` en `candidateCount`, zodat een
     behandelaar het oppakt.
- **Audit.** Het `/attachments`-endpoint van Dossiq legt `source: email-followup`
  en de bron-`messageId` vast op de activiteitentijdlijn van de klacht.

## Configuratie

De workflows lezen twee omgevingsvariabelen aan de kant van n8n:

| Variabele | Doel | Standaard |
| --- | --- | --- |
| `DOSSIQ_BASE_URL` | Basis-URL van de Nextcloud-instantie met Dossiq | `http://nextcloud` |
| `DOSSIQ_FROM_EMAIL` | Afzenderadres voor uitgaande mail | `consultations@gemeente.nl` |

De HTTP Basic-credential MOET het geconfigureerde serviceaccount rechten geven om:

- Te lezen en te schrijven onder `/index.php/apps/dossiq/api/complaints/*`.
- Te POSTen naar `/index.php/apps/dossiq/api/notifications/send`.

## De workflows lokaal controleren

Na het importeren van de JSON-bestanden in n8n:

1. **Intake.** Zet een `.eml`-bestand in de testfixture van de lokale mailadapter, wacht 5 minuten en controleer dat er een klacht met `ontvangstkanaal=email` verschijnt in `cases/klachten`.
2. **Termijnmonitor.** Start de workflow handmatig; met de seeddata van complaint-management bevat het antwoord 2 klachten met een waarschuwing en 1 te late klacht. Je ziet 3 notificaties in het uitvoeringslog.
3. **Bijlagematcher.** Roep de webhook aan met curl, met een payload met `subject: "Aanvullende stukken bij KLA-2026-0001"` en een nep-bijlagelijst. Controleer dat de activiteitentijdlijn van de klacht de nieuwe bijlage toont met `source: email-followup`.
