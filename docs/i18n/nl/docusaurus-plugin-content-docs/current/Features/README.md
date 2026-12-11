# Dossiq: overzicht van de functies

Dossiq is een Nextcloud-app voor zaakbehandeling (zaaksysteem) voor Nederlandse gemeenten. De app dekt algemene zaakbehandeling (zaakgericht werken), VTH (vergunningverlening, toezicht en handhaving), bezwaar en beroep, besluitvorming door B&W en automatisering van workflows. Alle gegevens staan in OpenRegister: Dossiq heeft geen eigen databasetabellen.

## Naleving van standaarden

| Standaard | Referentie | Status |
|----------|-----------|--------|
| GEMMA Generiek zaakafhandelcomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-f2dfbd0b-9d36-405c-bdbe-827f3296de29) | Gebouwd |
| GEMMA Zaakregistratiecomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-a97b6545-d5a7-485d-9b13-3ce22db5b9cf) | Gebouwd |
| GEMMA Zaaktypecataloguscomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-3ef9cdd9-631c-4d3e-88c3-f756423d6314) | Gebouwd |
| GEMMA Vergunning- Toezicht- Handhavingcomponent (VTH) | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-ca98dd6d-1c0b-43dc-a26e-61ebd1cd810d) | Gedeeltelijk |
| GEMMA VTH Fysieke Leefomgeving | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-0777c4b6-e7c5-4d42-9fe8-9b98e6bca8a6) | Gedeeltelijk |
| GEMMA Bezwaar- en beroepcomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-ec221e15-9b3c-411b-b2f0-c4527d59f25f) | Gebouwd |
| GEMMA Bestuurlijk activiteiten bewakingcomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-78153895-50be-4f02-aedb-083406347952) | Gedeeltelijk |
| GEMMA Mobiel-toezicht-en-handhavingcomponent | [gemmaonline.nl](https://gemmaonline.nl/index.php/GEMMA/id-f6140c23-112b-4859-a6da-ca96c89898a2) | Gepland |
| ZGW Zaken API (ZRC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| ZGW Catalogi API (ZTC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| ZGW Documenten API (DRC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| ZGW Besluiten API (BRC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| ZGW Autorisaties API (AC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| ZGW Notificaties API (NRC) | [zaakgerichtwerken.nl](https://zaakgerichtwerken.nl) | Gebouwd |
| TEC BPM RFP Template: Process Modeling | Secties 1.1–1.11 | Gedeeltelijk |
| TEC BPM RFP Template: Security Management | Secties 2.1–2.5 | Gedeeltelijk |
| TEC BPM RFP Template: Workflow Portal | Secties 5.1–5.6 | Gedeeltelijk |
| TEC BPM RFP Template: Monitoring & Management | Secties 6.1–6.6 | Gedeeltelijk |
| CMMN 1.1 (OMG) | Case Plan Model, HumanTask, Milestone | Gedeeltelijk |
| Forum Standaardisatie: REST-API Design Rules | [forumstandaardisatie.nl](https://forumstandaardisatie.nl/open-standaarden/rest-api-design-rules) | Gebouwd |
| Forum Standaardisatie: NL GOV CloudEvents | [forumstandaardisatie.nl](https://forumstandaardisatie.nl/open-standaarden/nl-gov-cloudevents) | Gepland |
| Awb (Algemene wet bestuursrecht) | Behandeltermijnen, bezwaar/beroep | Gebouwd |
| Woo (Wet open overheid) | Antwoordplicht binnen 4 weken, lakken | Gepland |
| DSO Omgevingsloket | Intake van VTH-vergunningen | Gepland |
| LHS (Landelijke Handhavingsstrategie) | 4×4-matrix voor handhavingsreacties | Gebouwd |
| StUF-ZKN / StUF-BG | Uitwisseling via verouderde SOAP/XML | Gepland |

## Functies

| Functie | Samenvatting | Standaarden | Status | Documentatie |
|---------|---------|-----------|--------|------|
| Zaakbehandeling | Maak zaken aan, volg ze en sluit ze af, met instelbare typen, statussen en termijnen | GEMMA Zaakafhandel, ZGW ZRC, CMMN 1.1 | Gebouwd | [case-management.md](case-management.md) |
| Zaaktypen | ZGW-compatibele catalogus van zaaktypen met statustypen, roltypen en eigenschapsdefinities | GEMMA ZTC, ZGW Catalogi API | Gebouwd | [case-types.md](case-types.md) |
| Zaaktype Configuratie | Veldkoppeling tussen het interne model van Dossiq en de Nederlandse ZGW-resourcetypen | ZGW ZRC/ZTC/BRC/DRC | Gebouwd | [zaaktype-configuratie.md](zaaktype-configuratie.md) |
| Takenbeheer | Taken gekoppeld aan zaken, met toegewezen personen, uiterste datums en een statuslevensloop | TEC BPM 5.1, CMMN HumanTask | Gebouwd | [task-management.md](task-management.md) |
| Rollen en besluiten | Rollen van betrokkenen bij een zaak toewijzen (behandelaar, initiator, adviseur) en formele besluiten vastleggen | GEMMA Zaakafhandel, ZGW BRC, ZGW ZRC Rol | Gedeeltelijk | [roles-decisions.md](roles-decisions.md) |
| Dashboard | Startpagina met KPI-kaarten (open, te laat, afgerond, mijn taken), statusgrafiek en werklijst | TEC BPM 5.3, 6.3 | Gebouwd | [dashboard.md](dashboard.md) |
| Mijn werk | Persoonlijke werkvoorraad met de zaken en taken die aan de huidige gebruiker zijn toegewezen | TEC BPM 5.1, 5.5 | Gebouwd | [my-work.md](my-work.md) |
| Werkvoorraad | Werkvoorraad op teamniveau met niet-toegewezen zaken die je kunt oppakken | TEC BPM 5.1, GEMMA Zaakafhandel | Gepland | [werkvoorraad.md](werkvoorraad.md) |
| Beheer | Nextcloud-beheerpaneel voor schemaconfiguratie, ZGW-koppeling en import van startgegevens | Nextcloud OCP | Gebouwd | [administration.md](administration.md) |
| Beheerinstellingen | Configuratiepagina voor koppelingen van register- en schema-UUID's en versie-informatie | Nextcloud OCP | Gebouwd | [admin-settings.md](admin-settings.md) |
| Integratie met OpenRegister | Alle gegevens staan als OpenRegister-objecten opgeslagen: Dossiq heeft geen eigen databasetabellen | OpenRegister API | Gebouwd | [openregister-integration.md](openregister-integration.md) |
| Startgegevens van het basisregister | Vooraf ingestelde zaaktypen (Bezwaar, Vergunning, Melding, VTH) die bij installatie worden geïmporteerd | GEMMA | Gebouwd | [base-register-seed-data.md](base-register-seed-data.md) |
| Workflow-engine | Visuele workflowbouwer zonder code, met statusknooppunten, voorwaarden en automatische acties | TEC BPM 1.1–1.6, BPMN 2.0 | Gebouwd | [workflow-engine-enhancement.md](workflow-engine-enhancement.md) |
| VTH-module | Zaaktypen en domeinschema's voor vergunningverlening, toezicht en handhaving | GEMMA VTH, DSO Omgevingsloket | Gedeeltelijk | [vth-module.md](vth-module.md) |
| Configuratie van VTH-workflows | Inspectiechecklists, handhavingswizard, LHS-matrix en VTH-startgegevens | GEMMA VTH Fysieke Leefomgeving, LHS | Gebouwd | [vth-workflow-configuration.md](vth-workflow-configuration.md) |
| Workflow bezwaar/beroep | Zaaktypen voor bezwaar en beroep volgens de Awb, met vooraf ingestelde workflows en tijdlijnen | GEMMA Bezwaar/Beroep, Awb Hoofdstuk 7 | Gebouwd | [bezwaar-beroep-workflow.md](bezwaar-beroep-workflow.md) |
| Workflow B&W-besluitvorming | Formele besluitvorming door B&W met een parafeerketen en meldingen | GEMMA Bestuurlijk activiteiten | Gebouwd | [besluitvorming-workflow.md](besluitvorming-workflow.md) |
| B&W-parafering | Digitale goedkeuringsroute via parafeerketens met gecontroleerd mandaat | GEMMA Bestuurlijk activiteiten | Gepland | nog niet gedocumenteerd |
| Ondersteuning van deelzaken | Hiërarchische zaken met koppeling tussen hoofd- en deelzaak, samengevatte indicatoren en ZGW-koppeling van hoofdzaak/deelzaken | ZGW ZRC-013, CMMN | Gebouwd | [deelzaak-support.md](deelzaak-support.md) |
| Doorlooptijddashboard | Analyse van de naleving van servicenormen, met verdeling van doorlooptijden, nalevingspercentage, trends en zaken met risico | Awb, Woo, TEC BPM 6.3–6.4 | Gebouwd | [doorlooptijd-dashboard.md](doorlooptijd-dashboard.md) |
| Signaleringswidgets | Zes widgets voor het Nextcloud Dashboard voor termijnwaarschuwingen, te late zaken, stilstaande zaken en herinneringen voor taken | Nextcloud Dashboard API | Gebouwd | [signalering-widgets.md](signalering-widgets.md) |
| Dashboardweergave van een zaak | Uitgebreide detailpagina van een zaak met statustijdlijn, panelen, taken, documenten en audittrail | CMMN, ZGW | Gebouwd | [case-dashboard-view.md](case-dashboard-view.md) |
| GIS-integratie | Kaartweergave van zaken, locatiekiezer, PDOK/WMS/WFS-lagen en een beveiligde GIS-proxy | BAG, BRK, PDOK | Gebouwd | [gis-integration.md](gis-integration.md) |
| Mijlpalen volgen | Belangrijke voortgangspunten per zaak met streefdatums, waarschuwingen bij overschrijding en een visuele tijdlijn | CMMN Milestone, TEC BPM 6.3 | Gepland | [milestone-tracking.md](milestone-tracking.md) |
| ZGW API's | De volledige reeks ZGW API's: ZRC, ZTC, DRC, BRC, AC, NRC. Voldoet aan de VNG Newman-testsuite | ZGW 1.x, VNG | Gebouwd | [zgw-apis.md](zgw-apis.md) |
| Zaakintake | Gestructureerd intakeformulier met keuze van het zaaktype, automatische nummering en berekening van de termijn | ZGW ZRC, DSO | Gepland | [zaak-intake-flow.md](zaak-intake-flow.md) |
| Klachtbehandeling | Klachtenprocedure volgens de Awb, met hoorzittingen, termijnen en doorverwijzing naar de ombudsman | Awb Hoofdstuk 9, GEMMA | Gepland | [complaint-management.md](complaint-management.md) |
| Inspraakbeheer | Inspraak van het publiek, met het verzamelen van reacties en een nota van beantwoording | Omgevingswet, Awb | Gepland | [consultation-management.md](consultation-management.md) |
| Woo-zaaktype | Verzoeken om openbaarmaking volgens de Wet open overheid, met lakken, zienswijze en publicatie | Woo, Forum Standaardisatie | Gepland | [woo-case-type.md](woo-case-type.md) |
| Legesberekening | Automatische berekening van gemeentelijke leges op basis van de legesverordening | Legesverordening | Gepland | [legesberekening.md](legesberekening.md) |
| Leges betalen via het portaal | Een inwoner betaalt de leges van een formulier voor de zaak die hij heeft ingediend, via shillinq | - | Gebouwd | [portal-fee-payment.md](portal-fee-payment.md) |
| E-mailintegratie voor zaken | Leg een mail uit Nextcloud Mail vast bij een zaak, of maak er een nieuwe zaak van, met de bijlagen | ZGW, Nextcloud Mail | Gebouwd | [case-email-integration.md](case-email-integration.md) |
| Afspraken plannen | Plan hoorzittingen, overleggen en inspecties die aan zaken gekoppeld zijn | Nextcloud Calendar | Gepland | [appointment-scheduling.md](appointment-scheduling.md) |
| Zaken delen en samenwerken | Zaken delen tussen afdelingen en gefedereerd, met toegang op basis van rollen | Nextcloud Federation | Gepland | [case-sharing-collaboration.md](case-sharing-collaboration.md) |
| Overdraagbare zaakdefinities | Zaaktypedefinities exporteren en importeren tussen omgevingen van Dossiq | OpenCatalogi | Gepland | [case-definition-portability.md](case-definition-portability.md) |
| Integratie met MijnOverheid | Zaakstatus en meldingen publiceren naar het landelijke portaal voor inwoners | Logius Berichtenbox, DigiD | Gepland | [mijn-overheid-integration.md](mijn-overheid-integration.md) |
| Mobiel Inspectie | Inspectiescherm voor mobiel gebruik met checklists, foto's maken, GPS en offline synchronisatie | GEMMA Mobiel toezicht | Gepland | [mobiel-inspectie.md](mobiel-inspectie.md) |
| Ondersteuning van StUF | Brug naar verouderde StUF-ZKN/BG via SOAP/XML om oudere overheidssystemen aan te sluiten | StUF-ZKN, StUF-BG | Gepland | [stuf-support.md](stuf-support.md) |
| Verwerking met AI-ondersteuning | Documenten samenvatten, automatisch classificeren, anonimiseren (Presidio) en het risico op termijnoverschrijding voorspellen | NL GOV, Nextcloud AI | Gepland | [ai-assisted-processing.md](ai-assisted-processing.md) |
| Vertaling van het register | Volledige vertaling naar Nederlands en Engels met de gettext/l10n-infrastructuur van Nextcloud | Forum Standaardisatie i18n | Gedeeltelijk | [register-i18n.md](register-i18n.md) |
| SaaS voor meerdere tenants | Scheiding tussen tenants, configuratie per tenant en NL Design System-thema per tenant | Nextcloud Groups | Gepland | [multi-tenant-saas.md](multi-tenant-saas.md) |
| Prometheus-metrics | Endpoint `/metrics` voor Prometheus, met metrics voor naleving van servicenormen en de omvang van wachtrijen | OpenMetrics | Gepland | [prometheus-metrics.md](prometheus-metrics.md) |
| Widget Zaak starten | Dashboardwidget om nieuwe zaken direct vanaf het Nextcloud-dashboard te starten | Nextcloud Dashboard API | Gebouwd | [start-case-widget.md](start-case-widget.md) |
| Basis van de app | Fundament van de PHP/Vue-app, koppeling met OpenRegister, Pinia-stores en buildsysteem | Nextcloud OCP | Gebouwd | [app-scaffold.md](app-scaffold.md) |

## Hoe elk gebied zich verhoudt tot de concurrentie

Eén regel per gebied van de pariteitsmatrix, uit [concurrentiepariteit, september 2026](../research/competitor-parity-2026-09.md), volgens ledger v10.1 en gap register v4.1 (2026-09-14). Het aantal voor dossiq is het aantal `yes`-antwoorden over de rijen van het gebied in de matrix van 206 rijen, gelezen op 2026-09-07 met de correcties van 2026-09-08 (`procest/_round2/compare/M1-functionality.md` in `ConductionNL/market-intelligence`). De [herlezing van 2026-09-13](../research/competitor-gap-re-read-2026-09-13.md) sloot na die telling twaalf rijen, en de regels zeggen welke. Rij-ID's zijn die van de matrix. Een voorvoegsel `Q` geeft een voorstel aan dat nog loopt. De aantallen van concurrenten zijn de gemeten kolommen in de tellingen in `procest/_round4/compare/`. Helpdesk is Frappe Helpdesk 1.30.1 en RT is Request Tracker 5.0.10, allebei toegevoegd door batch 9. De twee kolommen van batch 11, Gitea 23 en Taiga 32, staan op geen enkel gebied boven dossiq. Die van batch 12 wel: Huly 60 staat boven dossiq bij zaakkern, taken, documenten en zoeken, en Tuleap CE 65 bij rapportage, configuratie en toegang en privacy.

| gebied | dossiq | rijen waarop dossiq voorloopt | rijen waarop dossiq niet voorloopt |
|---|---|---|---|
| 1 Intake | 4 van 13 | Geen enkele echt. xxllnc Zaken 9, OpenCase, OTOBO, Odoo en Znuny 7, Helpdesk 6, RT 5. | 1.3 een zaak aanmaken vanuit een contactrecord, 1.8 geplande zaakreeksen (allebei wijzigingen in dossiq); 1.4 de wachtrij voor binnenkomende documenten (filinq). |
| 2 Zaakkern | 9 van 22 | 2.7 statusvocabulaire met kleur en volgorde, 2.12 een gesloten zaak heropenen, 2.15 eigen objecten op de zaak, allemaal gesloten door de herlezing. | 2.4 oppakken met één klik, wat alle drie de Nederlandse concurrenten een behandelaar bieden; 2.3 de versieketen van het zaaktype; 2.13 een lopende zaak opnieuw koppelen; 2.20 live updates op de zaakpagina. xxllnc 16, GZAC 13, Odoo en Helpdesk 11, Huly 10. |
| 3 Taken en fasen | 6 van 19 | 3.3 checklist per status en 3.10 flows die je vanuit de zaak start, gesloten door de herlezing; 3.23 de voorwaarde van een regel als gegevens. | 3.8 een taak krijgt standaard de behandelaar van de zaak; 3.22 een fase die werk boven haar capaciteit weigert; Q3.21 een afhankelijke termijn die zijn voorganger volgt. GZAC 14, xxllnc 11, OTOBO 10, Huly 9. |
| 4 Documenten | 7 van 23 | Gelijk met Deck, waarvan de zeven van de host komen, en boven elke andere niet-Nederlandse kolom op één na. | xxllnc 18, OpenCase 13, Huly 8 uit een eigen documentbeheer. De zes Files-rijen die Deck op dezelfde host haalt; 5.12 correspondenten van documenten; 4.19 de uitslag van de scan op de rij. |
| 5 Partijen en contacten | 5 van 13 | 5.3 opzoeken in BRP en KvK, 5.5 indicatie geheimhouding, 5.10 een BAG-object als partij, allemaal wettelijk; 5.1 partijen met rollen, gesloten door de herlezing. | 5.8 een gemachtigde op elk zaaktype; 5.2 het contactenregister; 5.11 abonnementen op registers. xxllnc 11, OpenCase 7. |
| 6 Communicatie | 4 van 14 | Geen enkele echt. Ronde 2 mat dat geen concurrent een ander product in de zaakpagina samenvoegt. Dossiq doet dat wel, met mail, afspraken, besluiten en uren als tabbladen. | 6.15 intern tegenover openbaar per tijdlijnitem, waar alleen dossiq op zakt; 6.18 antwoorden in threads op basis van mailheaders; 6.19 statuslabels voor inwoners; 6.20 ondertekende uitgaande webhooks. xxllnc 10, Znuny, Odoo en Helpdesk 7. |
| 7 Besluiten | 6 van 7 | Het hele gebied: 7.1 tot en met 7.6. Daar scoren vierentwintig van de zesentwintig niet-Nederlandse kolommen 0 van 7, Tuleap CE en Huly elk 1 op de lijst met uitkomsten, en xxllnc 3. | 7.7 het resultaat dat de archiefnominatie en bewaartermijn bepaalt (openregister). |
| 8 Termijnen | 8 van 10 | 8.1, 8.2, 8.3, 8.5, 8.6, 8.8, 8.9 en 8.10; xxllnc 7, de OTRS-forks en Odoo 5. Pasen, dat verder niets in zesentwintig niet-Nederlandse kolommen berekent. | 8.11 de verschuiving volgens de Atw, 8.12 een beheerde kalender, 8.17 opnieuw berekenen als de kalender verandert, Q8.16 telwijze per termijn: 30,4% van de opgeslagen termijnen valt op een niet-werkdag. 8.4 herinneringen als taken; 8.7 bewaartermijn op de zaak. |
| 9 Zoeken | 4 van 12 | 9.10 zoeken in eigen objecten, gesloten door de herlezing. | 9.11 zoekvelden voor taken; 9.16 een opgeslagen zoekopdracht als eigen plek; 9.1 en 9.12 centraal zoeken in het register. xxllnc 10, OTOBO, Odoo en RT 8, Helpdesk, Huly en Redmine 7, Tuleap 6. De 8 van RT is TicketSQL, een zoektaal met opgeslagen zoekopdrachten, grafieken en dashboards. |
| 10 Rapportage | 5 van 10 | 10.2, 10.3, 10.4, 10.6 en 10.9: widgets, export, procesanalyse, een rapportage-API en de audittijdlijn. | 10.1 instelbare KPI-dashboards; 10.7 een exportomgeving met vervaldatum; Q10.14 weigeringen met een status; Q10.15 verblijftijd op de werkkalender. xxllnc, Znuny, OTOBO, iTop en Tuleap 7, Helpdesk 6. |
| 11 Configuratie | 9 van 24 | 11.21 hoofd- en deelzaaktypen en 11.22 AVG-registervelden, gesloten door de herlezing; 11.27 de functie zit in de editie die je kunt uitrollen. | 11.23 mappen in de attribuutcatalogus; 11.17 beheer van objecttypen; Q11.31 schema's zonder scherm; 11.6 tot en met 11.8 pagina-indeling per zaaktype (buildiq). GZAC 18, xxllnc 13, Znuny, Odoo, RT en Tuleap 11, Helpdesk 10. |
| 12 Integraties | 11 van 23 | 12.1 ZGW API's, 12.2 Notificaties API, 12.4 StUF, 12.5 DSO, 12.6 de landelijke registraties, 12.16 PDOK, allemaal wettelijk; 12.17 de integratiepagina, gesloten door de herlezing. | 12.3 de Objecten API (openregister); 12.8 DigiD en eHerkenning voorbij de simulator (integriq); 12.9 Berichtenbox; 12.11 de leveranciersadapter voor documentgeneratie; Q12.25 opgegeven voorwaarden. |
| 13 Toegang en privacy | 6 van 16 | 13.11 het AVG-register per zaaktype, gesloten door de herlezing. | 13.18 volgers op een zaak, waar dossiq de enige `no` in de ledger is; 13.17 vervangend werk in Mijn werk; 13.23 een recht op een hoofdzaak dat ook voor de deelzaken geldt; 13.8 veldregels per toestand. xxllnc 11, OpenCase 7, Helpdesk en Tuleap 7, het hoogste van de tweeëntwintig gemeten niet-Nederlandse kolommen. |

De rijen in de laatste kolom komen uit het gap register, elk met één eigenaar. Bij 152 van de 161 gaps staat nu de OpenSpec-wijziging die ze oppakt, in de repository die er eigenaar van is. Zo kun je een rij in die kolom volgen naar een wijzigingsmap die je kunt openen. De negen zonder wijziging zijn bewuste nee's, feiten van het Nextcloud-platform of een voorstel dat wacht op een gemeten `yes`. De [resultaatpagina](../research/competitor-parity-2026-09.md#the-gap-register-counted-by-owner) telt ze per eigenaar, en de [OpenSpec-paraplu](https://github.com/ConductionNL/dossiq/pull/2643) opent de wijzigingen voor dossiq.

Een tweede ronde vroeg wat deze systemen doen waar de matrix nooit naar vroeg. Die vond 636 kandidaten in 71 clusters, waarvan 618 worden opgepakt door 94 wijzigingen in veertien repository's. Wat die ronde per gebied vond, en de tweeëntwintig besluiten die Ruben op 2026-09-14 nam, staan op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md).

## Dekking van de TEC BPM RFP Template

Dekking ten opzichte van de zaaksysteemmodule (is_module=1) van de [TEC BPM RFP Template](https://www.tec-consulting.de/):

| TEC-code | Functionaliteit | Functie |
|----------|------------|---------|
| 1.1 | Grafische ontwerper | Workflow-engine (SVG-canvas) |
| 1.2 | Workflow | Workflow-engine, Zaakbehandeling |
| 1.3 | Gebeurtenissen | ZGW Notificaties API, Signaleringswidgets |
| 1.4 | Taaktoewijzing | Takenbeheer, Rollen en besluiten |
| 1.5 | Bedrijfsregels | Naleving van ZGW-bedrijfsregels |
| 1.6 | Bedrijfscontroles | Workflowvoorwaarden (rolcontrole, veldwaarde, datumbereik) |
| 1.7 | Datamodellering | Integratie met OpenRegister (dossiq_register.json) |
| 1.8 | Koppeling van procesvariabelen | Workflow-engine (acties die velden bijwerken) |
| 1.9 | Handmatige of door gebruikers gestarte taken | Takenbeheer, Zaakintake |
| 1.10 | Uiterste datums | Zaaktermijnen, Mijlpalen volgen, Doorlooptijd |
| 1.11 | Koppeling van processen | Ondersteuning van deelzaken, deelzaken aanmaken |
| 2.1 | Rollen en gebruikers | Rollen en besluiten |
| 2.2 | Rolbeheer | Zaaktypen (schema roleType) |
| 2.3 | Gebruikersprofielen | Mijn werk, Werkvoorraad |
| 2.4 | Algoritmen voor gebruikerstoewijzing | Werkvoorraad (oppakken), taaktoewijzing |
| 2.5 | Timers | Termijnbewaking, signalering |
| 3.2 | Versiebeheer | Overdraagbare zaakdefinities |
| 3.4 | Exportformaat | Overdraagbare zaakdefinities |
| 3.5 | Importformaat | Startgegevens van het basisregister |
| 4.1–4.7 | Formulierbeheer | Zaakintake, VTH-workflow (gepland) |
| 5.1 | Takenlijst | Mijn werk, Werkvoorraad |
| 5.2 | Volglijst | Signaleringswidgets |
| 5.3 | Rapporten | Doorlooptijddashboard |
| 5.4 | Zoeken en opvragen | Zaakbehandeling (filters in de lijstweergave) |
| 5.5 | Taakinformatie | Takenbeheer, Dashboardweergave van een zaak |
| 5.6 | Samenwerking | Zaken delen en samenwerken |
| 6.1 | Beheer van instanties | Zaakbehandeling (CRUD) |
| 6.2 | Workflows starten | Zaakintake, Workflow-engine |
| 6.3 | Workflows bewaken | Doorlooptijddashboard, Signaleringswidgets |
| 6.4 | Workflowstatistieken | Doorlooptijddashboard |
| 6.5 | Audittrails | Zaakbehandeling (audittrail), Integratie met OpenRegister |
| 6.6 | Organisatie van middelen | Rollen en besluiten, SaaS voor meerdere tenants |
| 7.1 | Prestatiegegevens | Prometheus-metrics, Doorlooptijddashboard |
| 7.2 | Trendanalyse | Doorlooptijddashboard (trend over 12 maanden) |

## Koppeling van spec naar functie

De skill `/opsx:archive` gebruikt dit om bij het archiveren van een wijziging het juiste functiedocument bij te werken.

```
case-management       → case-management.md
case-types            → case-types.md
task-management       → task-management.md
roles-decisions       → roles-decisions.md
roles-decisions-mvp   → roles-decisions.md
dashboard             → dashboard.md
dashboard-mvp         → dashboard.md
my-work               → my-work.md
admin-settings        → admin-settings.md
administration        → administration.md
openregister-integration → openregister-integration.md
base-register-seed-data → base-register-seed-data.md
workflow-engine-enhancement → workflow-engine-enhancement.md
vth-module            → vth-module.md
vth-workflow-configuration → vth-workflow-configuration.md
bezwaar-beroep-workflow → bezwaar-beroep-workflow.md
besluitvorming-workflow → besluitvorming-workflow.md
bw-parafering         → bw-parafering.md
deelzaak-support      → deelzaak-support.md
doorlooptijd-dashboard → doorlooptijd-dashboard.md
signalering-widgets   → signalering-widgets.md
gis-integration       → gis-integration.md
milestone-tracking    → milestone-tracking.md
zaak-intake-flow      → zaak-intake-flow.md
zaaktype-configuratie → zaaktype-configuratie.md
complaint-management  → complaint-management.md
consultation-management → consultation-management.md
woo-case-type         → woo-case-type.md
legesberekening       → legesberekening.md
case-email-integration → case-email-integration.md
appointment-scheduling → appointment-scheduling.md
case-sharing-collaboration → case-sharing-collaboration.md
case-definition-portability → case-definition-portability.md
mijn-overheid-integration → mijn-overheid-integration.md
mobiel-inspectie      → mobiel-inspectie.md
stuf-support          → stuf-support.md
ai-assisted-processing → ai-assisted-processing.md
register-i18n         → register-i18n.md
multi-tenant-saas     → multi-tenant-saas.md
prometheus-metrics    → prometheus-metrics.md
case-dashboard-view   → case-dashboard-view.md
werkvoorraad          → werkvoorraad.md
case-management-extended → case-management.md
case-sharing-collaboration → case-sharing-collaboration.md
zgw-autorisaties-api  → zgw-apis.md
zgw-documenten-api    → zgw-apis.md
zgw-notificaties-api  → zgw-apis.md
zgw-newman-test-suite → zgw-apis.md
zgw-business-rules-compliance → zgw-apis.md
create-dossiq-app    → app-scaffold.md
dossiq-app-scaffold  → app-scaffold.md
dossiq-object-store  → app-scaffold.md
dossiq-case-management → case-management.md
start-case-widget     → start-case-widget.md
```
