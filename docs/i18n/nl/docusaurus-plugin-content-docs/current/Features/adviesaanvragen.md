# Adviesaanvragen (consultaties tussen afdelingen)

> **n8n-workflows:** zie [`docs/n8n-consultation-workflows.md`](../n8n-consultation-workflows.md) voor de webhookcontracten en de installatiehandleiding.
> **Let op:** [`consultation-management.md`](consultation-management.md) gaat over publieksparticipatie en inspraak. Deze pagina gaat over **adviesaanvragen tussen afdelingen en aan externe adviseurs**, geleverd door de change `consultation-management`.

Gestructureerde adviesaanvragen tussen afdelingen en aan externe adviseurs, als volwaardige entiteit in Dossiq. Ze vervangen informele adviesuitwisseling per e-mail door afstemming tussen afdelingen die je kunt volgen en controleren, volgens Awb-artikelen 3:5-3:9.

## Specs

- `openspec/changes/consultation-management/specs/consultation-management/spec.md`

## Functies

### Adviesaanvraag als volwaardige entiteit (V1)
- Adviesaanvragen worden opgeslagen als OpenRegister-objecten, gekoppeld aan een bovenliggende `case`.
- Automatisch gegenereerd nummer `ADV-{year}-{seq}`.
- Navigatie in twee richtingen tussen adviesaanvraag en zaak.

### Levensloop met bewaking van termijnen (V1)
- Statusovergangen: `open` → `ontvangen` → `in_behandeling` → `advies_uitgebracht` → `afgesloten` (plus `ingetrokken`).
- Termijnwaarschuwing op T-5 (instelbare marge) en escalatie bij overschrijding, aangestuurd door n8n.
- Verzoeken om verlenging met een goedkeuringsstap.

### Gestructureerde uitwisseling van documenten (V1)
- Contextdocumenten worden vanuit de bovenliggende zaak gekoppeld (niet gekopieerd).
- De geraadpleegde partij uploadt het advies via de zaakmap (`Adviezen/{ADV-...}/`). De versiegeschiedenis van documenten blijft bewaard.
- Afgebakende toegang tot documenten dwingt de vertrouwelijkheidsregels van de BIO af.

### Integratie in de activiteitentijdlijn (V1)
- Alle zes gebeurtenissen in de levensloop staan op volgorde in de activiteitentijdlijn van de zaak.
- Gebeurtenissen met een overschreden termijn vallen visueel op (rood/oranje).

### Dashboardwidgets en kpi's (V1)
- Widget "Openstaande adviesaanvragen" per afdeling.
- Prestatiecijfers voor coördinatoren (gemiddelde reactietijd, percentage op tijd, verdeling van de adviesuitkomsten).
- Waarschuwingen bij knelpunten als meer dan 20% van de aanvragen bij een instantie te laat is.

### Instelbare soorten adviesaanvragen per zaaktype (V1)
- De beheerder legt per zaaktype verplichte en optionele soorten adviesaanvragen vast.
- Verplichte adviesaanvragen worden automatisch aangemaakt bij het aanmaken van de zaak. Tot ze zijn afgerond, kan de zaak niet door naar de mijlpaal voor het besluit.

### Register van adviesinstanties (V1)
- `advisoryBody`-records voor interne afdelingen (op basis van een Nextcloud-groep) en externe organisaties (e-mail plus beveiligde antwoordlink).
- Specialisaties als doorzoekbare tags.

### Parallelle en opeenvolgende adviesaanvragen (V1)
- Parallel: de zaak gaat pas verder als alle verplichte aanvragen zijn afgerond.
- Opeenvolgend: een aanvraag wacht tot een andere adviesaanvraag eerst is afgerond.

### Toewijzen en opnieuw toewijzen (V1)
- De coördinator wijst een bepaalde gebruiker binnen de geraadpleegde afdeling aan.
- Bij opnieuw toewijzen krijgen zowel de oude als de nieuwe behandelaar een melding.

### Externe adviesinstantie via beveiligde link (V1)
- Token van 256 bits voor eenmalig gebruik. Het verloopt bij afsluiting of na 90 dagen.
- De externe instantie antwoordt via de beveiligde link (adviesdocument, uitkomst en notities).
- Alle toegang wordt gelogd voor BIO 8.3.1.

### Integratie met n8n-workflows (V1)
- `consultation-deadline-monitor`: dagelijkse waarschuwing op T-5 en escalatie bij overschrijding.
- `consultation-email-fanout`: melding aan externe adviesinstanties.
- `consultation-bottleneck-detection`: dagelijkse waarschuwing als het percentage te late aanvragen een drempel overschrijdt.

## Entiteiten

- `consultation`
- `adviceResponse`
- `advisoryBody`

Zie [ADR-000](https://github.com/ConductionNL/dossiq/blob/development/openspec/architecture/adr-000-data-model.md) voor de velddefinities.
