# Marktanalyse

Deze pagina zet dossiq af tegen de systemen die een gemeente of een mkb-bedrijf anders zou kopen. De eerste versie is geschreven voordat er één concurrent was geïnstalleerd, en dat was te merken: elke landschapstabel was een verzameling claims van featurepagina's. Sinds september 2026 zijn de getallen op deze pagina gemeten. In het pariteitsregister staan dertig kolommen, waarvan zesentwintig geïnstalleerd en doorlopen, en elke score hieronder is een aantal `yes` op de 180 domeinneutrale rijen, volgens register v10.1 en gap register v4.1 (2026-09-14). De methode, de telregel, de wettelijke splitsing en de volledige ranglijst staan op [concurrentiepariteit, september 2026](../research/competitor-parity-2026-09.md); de links achter elke cel staan op [bronnen over concurrenten](../research/competitor-sources.md). Een tweede ronde vroeg wat deze systemen hebben waar onze lijst nooit naar vroeg, en die staat op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md).

## Samenvatting

Zaakbeheer is coördinatie: werk volgen, het toewijzen, termijnen halen, documenten beheren en besluiten vastleggen. Nextcloud levert al taken, bestanden, chat, agenda en activiteit, en dossiq regisseert die in plaats van ze opnieuw te bouwen. Dat is nog steeds de positionering, en het doorlopen bevestigde het deel ervan dat meetbaar is: Deck, een kanbanbord op dezelfde host, haalt zeven van de 23 documentrijen dankzij één feit, namelijk dat een bijlage een bestand in Files is, en dossiq krijgt er zes daarvan op dezelfde host voor dezelfde prijs.

Wat het doorlopen weerlegde, is de claim dat niets anders deze ruimte bezet. OpenCase, een Deens gemeentelijk zaaksysteem op Nextcloud, scoort 58 van 180. Twee forks van een Duitse servicedesk, OTOBO en Znuny, en de projectmodule van een Belgisch ERP, Odoo, scoren 78, 73 en 78 tegen 71 voor dossiq. Frappe Helpdesk passeert ons met één rij, 72. dossiq staat zevende van zesentwintig doorlopen kolommen op de vergelijkbare helft, in de eigen familie achter xxllnc Zaken met 125 en GZAC met 82. Waar dossiq voorop loopt, is waar de wet zit: 6 van 7 besluitrijen, 8 van 10 termijnrijen en 13 wettelijke `yes`-antwoorden die geen enkel niet-Nederlands systeem ook maar één keer scoort.

## Wat er sinds juli is veranderd

De claims die deze pagina vóór het doorlopen deed, en wat het corpus vond. Rijen verwijzen naar `procest/…`-bestanden in `ConductionNL/market-intelligence`, of naar het gap register in `procest/_gaps/`.

| wat de pagina zei | wat er gemeten is | vervangen door |
|---|---|---|
| "No case management solution exists in Nextcloud." | OpenCase 1.1.0 (Lamotech) is een gemeentelijk zaaksysteem op Nextcloud, doorlopen in ronde 2: 62 yes van 206, 58 van 180. Deck scoort 37 van 180 (`_round4/compare/eighteen-system-tally.md`). | De tabel van het Nextcloud-ecosysteem hieronder, met beide kolommen. |
| "Nextcloud Deck: Kanban board for tasks, not case management." | Gemeten op 37 van 180, gelijk met Kanboard, en de eerste niet-Nederlandse kolom die zeven documentrijen haalt, allemaal van Nextcloud (`nextcloud-deck/round4/open-core.md`). Batch 12 vond er nog twee die zeven en acht halen met een eigen documentbeheer, Tuleap CE en Huly. Een kaart is geen zaak, en dat zijn elf eerlijke `no`-antwoorden. | Dezelfde tabel. |
| "Jira Service Management: developer-friendly ITSM, not case management." | Beoordeeld op basis van de documentatie op 83 van 180, boven elke doorlopen niet-Nederlandse kolom, ingedeeld als `documented, not driven` en afgedrukt als bovengrens (`_round4/compare/findings-batch8.md`). | De tabel van de issue- en ticketfamilie. |
| Redmine als de opensourcevergelijking die een koper noemt. | Een koper die dossiq met "Redmine" vergelijkt, krijgt heel waarschijnlijk Easy Redmine 16.0 te zien, op basis van documenten beoordeeld op 86 van 180. De kern is Redmine onder GPL-2.0; alles wat Easy schreef, staat ernaast onder een commerciële licentie die de cloudkoper misschien niet eens leest (`_round4/compare/open-core-batch10.md`). | De tabel van de issue- en ticketfamilie, en de elfde opencorevorm. |
| "Valtimo/GZAC: proprietary core (Ritense)." | De monorepo is openbaar onder EUPL-1.2 en is doorlopen: 86 van 206, 82 van 180. Slechts gedeeltelijk open core: twee gesloten gepubliceerde npm-pakketten in de releasebuild (`valtimo/round2/`). | De tabel van de Nederlandse overheid. |
| "OpenZaak: API-only, no end-user UI." | OpenZaak zelf is niet doorlopen. De gemeentelijke frontend ervan, Dimpact ZAC, is gelezen: 69 yes, 61 partial, 76 no op 206, en ZAC heeft geen eigen data, dus 26 van de 76 missers verwijzen naar een externe component (`zac/round3/`). | De tabel van de Nederlandse overheid, met ZAC als kolom en de bijbehorende kanttekening. |
| "No CRM-to-case flow: no competitor has native request-to-case conversion with a built-in CRM." | Rij 1.3, een zaak aanmaken vanuit een contactrecord: xxllnc Zaken `yes`, dossiq `partial`, eigenaar dossiq (`_gaps/gap-register.md`). Odoo deelt de top van het niet-Nederlandse corpus vanuit een platform waarvan de CRM in dezelfde boom zit. | Ingetrokken. De rij is een gap van dossiq. |
| "Federated cross-org cases: no case system has this. Only Dossiq can share case data across organizations." | Nooit gemeten als matrixrij. | Ingetrokken als overtreffende trap; hieronder behouden als ontwerpclaim, gemarkeerd als ongemeten. |
| "Calendar-native deadlines" als voordeel. | De termijnengine is het grootste gemeten defect: 30,4% van de termijnen die dossiq opslaat, valt op een zaterdag, zondag of Nederlandse feestdag, en niets schuift ze door naar de volgende werkdag zoals de Algemene termijnenwet vereist (`_round4/compare/deadline-engines.md`). OpenProject heeft de beste engine van het corpus. | De risicotabel, eerste rij. |
| "Talk rooms per case: no BPM engine has this." | Niet gemeten. Wat ronde 2 wel mat: geen concurrent neemt een ander product op in de zaakpagina, wat dossiq doet met mail, afspraken, besluiten en uren als leaf-tabbladen (`_round2/compare/M3-integrations.md`). | Vervangen door de gemeten zin. |
| "Heavyweight deployment: BPM engines require Java/Spring stacks." | De vier niet-Nederlandse systemen boven dossiq zijn Perl (OTOBO, Znuny), Python (Odoo) en Python op een lowcodeframework (Frappe Helpdesk). Het gewicht van de installatie besliste niets in de ranglijst. | Uit de gaptabel geschrapt. |
| "~40-50% infrastructure free." | Een ongemeten percentage. De gemeten versie is de zeven documentrijen van Deck via Files, waarvan dossiq er zes op dezelfde host krijgt (`_round4/compare/fourteen-system-tally.md`). | De gemeten zin. |
| Risico: "Feature gap vs enterprise BPM: high." | Camunda en Flowable zijn nooit doorlopen. Het gemeten risico ligt elders: twee helpdeskforks en de projectmodule van een ERP scoren hoger dan dossiq op de vergelijkbare helft, en dossiq is de enige `no` in het register op volgers (13.18). | De risicotabel. |
| Enterprise-SaaS-prijzen per gebruiker per maand. | Niet-geverifieerde marketingcijfers. ServiceNow staat als `docs only` in het register en is nooit beoordeeld; Monday.com, Power Automate en Kissflow staan helemaal niet in het register. | Verwijderd. |

Eén claim die deze pagina nooit deed, maar een koper wel. Een dieptestudie las wat een kenmerk werkelijk kan, 54 mogelijkheden over elf systemen en dossiq, en dossiq komt als elfde van twaalf uit. xxllnc Zaken scoort 43, Valtimo 34 en Dimpact ZAC met OpenZaak Catalogi erachter 33, tegen 21 voor dossiq. De achterstand is geconcentreerd en niet verspreid: dossiq scoort nul `yes` op de dertien veldtypen, de helft waar een demo uit bestaat, en is alleen concurrerend op de structuur van het zaaktype, de helft die het ZGW-model ons gaf. De ranglijst, de vier groepen en de tweede lezer die ZAC, Valtimo en OpenCase opnieuw telde, staan op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md), uit `_round4/discovery/casetype-configurability.md`.

Wat de verkenningsronde openliet, heeft Ruben op 2026-09-14 gesloten. Er zijn tweeëntwintig besluiten genomen, en zes wijken af van wat het bestand aanbeval: alle vijf geparkeerde kandidaten weer oppakken, de promotiedrempel leggen bij relevantie in plaats van bij het aantal systemen dat de rij haalt, het archiveringsproces in openregister plaatsen in plaats van in filinq, de bestaande soft delete van openregister gebruiken in plaats van een nieuwe prullenbakstatus, het mailaccount aan Nextcloud Mail geven in plaats van aan integriq, en de twintig `not`-kandidaten opnieuw beoordelen met een mkb-bril, omdat het product een brede markt bedient, mkb inbegrepen. Elk besluit en de onderbouwing staan op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md).

Twee claims uit de uitwerking van juli die het register ook corrigeerde: "Zaaktype versioning" stond als opgeleverd gemarkeerd, en de matrix leest alleen een versieketen op `workflowTemplate` (rij 2.3, door de herlezing teruggebracht tot S); "Delegation / vervanging & waarneming" stond als opgeleverd gemarkeerd, en de registratie bestaat, terwijl de lijsthelft nergens wordt aangeroepen (rij 13.17). Beide staan in de [herlezing](../research/competitor-gap-re-read-2026-09-13.md) en in de [OpenSpec-paraplu](https://github.com/ConductionNL/dossiq/pull/2643).

## 1. Concurrentielandschap

Scores zijn het aantal `yes` van de 180 domeinneutrale rijen, met het gecombineerde cijfer op 206 rijen tussen haakjes waar het corpus dat afdrukt. `driven` betekent geïnstalleerd, gevuld met Nederlandse gemeentelijke zaken en in een browser doorlopen; `documented` betekent beoordeeld op basis van documentatie en afgedrukt als bovengrens; `not driven` betekent dat het systeem alleen landschap is en geen score heeft.

### Nextcloud-ecosysteem

| systeem | klasse | 180 | open core | wat er gevonden is |
|---|---|---|---|---|
| OpenCase 1.1.0 (Lamotech) | driven | 58 (62 van 206) | ja: een aparte, niet-openbare enterprise-editie bevat AI, digitale post, CPR en CVR | Een Deens gemeentelijk zaaksysteem op Nextcloud, en het enige zaaksysteem op de host van dossiq. Sterk op documenten (13 van 23) en partijen (7 van 13); kan geen achterstallige zaken tonen. |
| Nextcloud Deck 1.18.4 | driven | 37 | nee, en geen vorm: er wordt niets achtergehouden | Zeven documentrijen via Files: versies, verlopende shares, vergrendeling, prullenbak, voorbeeldweergave en bestandsbeheer. Geen veld, nummer, partij, termijn of resultaat op een kaart. |
| Nextcloud Tasks, Nextcloud Forms | not driven | | | CalDAV-taakitems en een bouwer voor intakeformulieren. Geen zaaklevenscyclus, rollen of besluiten. Ongemeten. |

### Nederlandse overheid (zaakgericht werken)

Ronde 2 doorliep vier Nederlandse systemen tegen de matrix van 206 rijen (`_round2/compare/M1-functionality.md`); ronde 3 las Dimpact ZAC tegen dezelfde rijen. De cijfers op 180 rijen komen uit `_round4/compare/twenty-six-system-tally.md`.

| systeem | klasse | 180 | 206 (yes / partial / no) | open core | wat er gevonden is |
|---|---|---|---|---|---|
| xxllnc Zaken (Zaaksysteem) | driven | **125** | 136 / 40 / 30 | niet vastgesteld | De top van het corpus. Documenten 18 van 23, partijen 11 van 13, zoeken 10 van 12, intake 9 van 13. Drie UI-generaties in één product; vijftien klikken om een zaak aan te maken. |
| GZAC / Valtimo 13.4.1 | driven | 82 | 86 / 55 / 65 | gedeeltelijk: twee gesloten gepubliceerde npm-pakketten | Configuratie 18 van 24 en taken 14 van 19 op een BPMN-engine (Operaton). Een Admin-groep met 13 onderdelen; twaalf klikken om een zaak aan te maken; kan geen achterstallige zaken tonen. |
| dossiq | driven | 71 | 84 / 87 / 35 | nee: 0 treffers op entitlements | Besluiten 6 van 7 en termijnen 8 van 10 gaan aan kop van elke kolom; documenten 7 van 23 en zoeken 4 van 12 niet. Vier klikken om een zaak aan te maken. |
| OpenCase 1.1.0 | driven | 58 | 62 / 46 / 98 | ja, zie hierboven | Zie de Nextcloud-tabel. |
| Dimpact ZAC 1.0.316 | gelezen, niet doorlopen | | 69 / 61 / 76 | niet vastgesteld | Een zaakcomponent boven Open Zaak. ZAC heeft geen eigen data: de zaak, de documenten en de bewaartermijnen staan in Open Zaak, dus 26 van de 76 missers verwijzen naar een externe component en de kolom scoort om een structurele reden laag. |
| OpenZaak, Rx.Mission, Decos JOIN, Mozard, PinkRoccade iZaaksuite, Atabix, Visma Circle | not driven | | | Per leverancier staat verkenningsmateriaal uit ronde 1 in het corpus. OpenZaak is de API-component waar ZAC voor staat; de andere zijn commercieel en zijn nooit geïnstalleerd. |

Wat ronde 2 in woorden concludeerde (`_round2/compare/M1-functionality.md`, "Where all three rivals have it and we do not"): de set rijen die elke Nederlandse concurrent haalt en dossiq niet, telde bij het lezen zeven en slinkt tot hooguit twee, waarschijnlijk één, zodra verouderde cellen zijn gecorrigeerd: een zaak met één klik naar je toe trekken (rij 2.4), wat alle drie een behandelaar bieden en wat dossiq nog steeds via het bewerken van een veld laat doen. De [herlezing](../research/competitor-gap-re-read-2026-09-13.md) bevestigt 2.4 als gap en opent `case-claim-action`.

Waar dossiq voor ligt op alle drie, gemeten in de bestanden van ronde 2 (`data.strengths` in het register): een aftelling tot de termijn en een lijst met achterstallige zaken op elke zaak, waar OpenCase en GZAC helemaal geen achterstallige zaken kunnen tonen; configuratie onder het tandwiel van de instellingen in plaats van in het menu; één index- en detailpatroon voor elke verzameling; een zaak aanmaken in vier klikken tegen vijftien en twaalf; een zaakindex over typen heen met een mappenzijbalk; en leaf-tabbladen van andere apps, weergegeven binnen de zaak.

### Issue- en ticketsystemen, de derde familie

Door Ruben vastgesteld op 2026-09-12: issuetrackers, helpdesks en borden zijn een derde concurrentenfamilie, in het dagelijks gebruik dichter bij dossiq dan een BPM-engine. Tweeëntwintig zijn geïnstalleerd en doorlopen en vier op basis van documenten beoordeeld (`_round4/compare/README.md`). De kolom open core noemt de vorm uit de veertien die de ronde vond; de resultaatpagina legt elke vorm uit.

| systeem | familie | licentie | klasse | 180 | open core |
|---|---|---|---|---|---|
| OTOBO 11.0.17 | ticket | GPL-3.0 | driven | **78** | nee: 45 gratis pakketten, geen enkel geprijsd; vier kernmogelijkheden worden uitgeschakeld geleverd |
| Odoo 19.0 Community | projectbeheer | LGPL-3.0 | driven | **78** | ja, door afwezigheid met een label: 21 `to_buy`-records en 45 upgradebadges voor een privé Enterprise-boom |
| Znuny 7.3.6 | ticket | AGPL-3.0 en GPL | driven | **73** | nee: 37 leverancierspakketten, geen enkel geprijsd |
| Frappe Helpdesk 1.30.1 | ticket | AGPL-3.0 | driven | **72** | nee: AGPL in beide repositories, nul treffers voor een sleutel of een betaalmuur; een dunne app op een dik framework |
| Request Tracker 5.0.10 | ticket | GPL-2.0 | driven | 65 | nee: niets achtergehouden, de extensies staan op CPAN onder dezelfde licentie, de leverancier verkoopt uren en hosting |
| Tuleap CE 17.5 | ALM-suite | GPL-2.0 | driven | 65 | ja, de dertiende vorm: de open editie controleert een Ed25519-licentie die ze nooit kan bezitten, en negentien Enterprise-plug-ins ontbreken. De broncode is sinds 2026-09-13 niet meer openbaar |
| Huly v0.7.426 | issue en werkruimte | EPL-2.0 | driven | 60 | helemaal geen poort, en de veertiende vorm: de eigen self-host-compose van de leverancier draait 1 van 22 services en 6 van 14 pods, zonder te vermelden wat er ontbreekt |
| iTop 3.2.3 | ITSM en CMDB | AGPL-3.0 | driven | 58 | ja, als catalogus: 33 gesloten extensies in de store, geen enkele in de boom |
| GLPI 11.0.8 | ITSM-helpdesk | GPL-3.0 | driven | 56 | nee |
| osTicket 1.18.4 | ticket | GPL-2.0 | driven | 55 | nee; acht gratis mogelijkheden in een aparte, verouderde repository |
| Zammad 7.1.3 | helpdesk | AGPL-3.0 | driven | 53 | nee |
| OpenProject 16.6.10 | issue en project | GPL-3.0 | driven | 46 | ja: 32 features afgeschermd tijdens runtime, vier daarvan verslechteren ongemerkt |
| Redmine 7.0.1 | issue | GPL-2.0 | driven | 43 | nee; plug-ins en een propriëtaire fork worden ernaast verkocht |
| Nextcloud Deck 1.18.4 | kanban | AGPL-3.0 | driven | 37 | nee, geen vorm |
| Kanboard 1.2.54 | kanban | MIT | driven | 37 | nee: 163 plug-ins van derden, geen enkele geprijsd in de directory |
| GitLab CE 19.3.2 | forge-issues | MIT | driven | 36 | ja, door aftrekking: de betaalde code wordt bij het bouwen verwijderd, 1.616 lege naden |
| Vikunja 2.6.0 | taak | AGPL-3.0 | driven | 35 | ja, een poort die verbergt: drie betaalde features in de AGPL-boom die bewust met 404 antwoorden |
| Taiga 6.10.2 | agile projectbeheer | MPL-2.0 | driven | 32 | nee, en geen vorm: nul treffers, de leverancier verkoopt hosting van deze code. Telemetrie staat standaard aan en stuurt elke nacht de eigen URL van de instantie |
| Forgejo 16.0.4 | forge-issues | GPL-3.0 | driven | 23 | nee; een gesloten afgeleide is bewust niet beschikbaar |
| Gitea 1.27.3 | forge-issues | MIT | driven | 23 | nergens een poort, en de twaalfde vorm: de beheerder verkoopt Gitea Enterprise en Gitea Cloud, zonder enig spoor van beide in de boom |
| Plane Community 1.4.2 | issue | AGPL-3.0 | driven | 22 | ja: de betaalde features ontbreken, alleen de naden zijn er nog |
| FreeScout 1.8.240 | ticket | AGPL-3.0 | driven | 22 | ja: 72 van 75 modules geprijsd, de betaalmuur dwars door de gratis helft |
| Easy Redmine 16.0 | issue en project | GPL-2.0-kern, ESCLv2.0-laag | documented | 86, bovengrens | ja, de elfde vorm: een source-available propriëtaire laag op een GPL-kern, verkocht als open source; 22 cellen noemen het Platform-abonnement en 9 een add-on |
| Jira Service Management Cloud | ITSM | propriëtair | documented | 83, bovengrens | ja, per abonnement: een abonnemententabel, 16 cellen Premium, 8 Enterprise |
| YouTrack 2026.2 | issue | propriëtair | documented | 78, bovengrens | nee: boven tien gebruikers en drie agents wordt niets achtergehouden |
| Jira Software Data Center 11.3 | issue | propriëtair | documented | 64, bovengrens | nee boven het gebruikersniveau; de servicehelft is een tweede licentie, en de verkoop aan nieuwe klanten is op 2026-03-30 gestopt |

Gitea en Forgejo zijn voor elke vraag in de matrix één product: elk 23 yes en 48 partial, en 0 van de 206 rijen verschillen. Batch 12 sloot de set niet-doorlopen systemen die de kandidatentabel sinds ronde 3 meedroeg.

Drie dingen die de familie als geheel zegt. Een product dat is gebouwd rond het eigen werk van een team, heeft geen partij, geen documentrecord, geen besluit en geen termijnengine, en dat zijn 53 rijen verdeeld over vier secties; de helpdesks doen het beter dan de borden, omdat een helpdesk is gebouwd rond iemand buiten de organisatie. Elke niet-Nederlandse kolom scoorde 0 van 7 op besluiten tot batch 12, en Tuleap en Huly scoren elk 1, allebei op dezelfde rij: een uitkomstenlijst die per type wordt ingesteld. Niemand buiten de Nederlandse familie scoort een besluit, een besluitbrief, een Woo-beoordeling of een plek voor bezwaar. En copyleft bewijst niets over wat je kunt uitrollen: de meeste van deze bomen zijn GPL, LGPL of AGPL, en daartussen zit elke opencorevorm die een grep heeft gevonden.

### BPM-engines en platforms voor zaakbeheer

Geen van deze is doorlopen. Ze blijven op de pagina als landschap, omdat een aanbesteding ze noemt, en ze hebben geen score.

| systeem | positionering | waarom het geen kolom is |
|---|---|---|
| Camunda 8 | procesorkestratie, BPMN en DMN | Een procesengine, geen zaaksysteem; de rijen die het zou scoren zijn sectie 3 en 11. Verkenning in het corpus onder `camunda/`. |
| Operaton | de opensourcefork van Camunda 7 | De engine onder GZAC, al via GZAC gemeten. |
| Flowable | BPM met CMMN 1.1 | Niet geïnstalleerd. Verkenning in het corpus onder `flowable/`. |
| Bonita, jBPM, ProcessMaker | lowcode-BPM | Niet geïnstalleerd. |
| Appian, Pega | commerciële lowcodeplatforms | Gesloten, geen proefversie zonder verkooptraject. |
| ArkCase, CaseFabric, Alfresco | zaak- en contentbeheer | ArkCase werd in ronde 4 voor het eerst genoemd en is de volgende kandidaat buiten de drie families; Alfresco is gearchiveerd. |

### Enterprise-SaaS

Alleen cloud. ServiceNow en de ITSM-producten in de laatste rij staan als `docs only` in het register, opgenomen voor het landschap en nooit als bewijs; Monday.com, Power Automate en Kissflow staan niet in het register en staan hier alleen omdat een aanbesteding ze noemt.

| systeem | positionering | waarom niet, voor een gemeente |
|---|---|---|
| ServiceNow | marktleider ITSM | Alleen SaaS, geen self-hosting, geen Nederlandse wettelijke rijen. |
| Monday.com | werkbeheer | Alleen SaaS, geen zaakmodel. |
| Microsoft Power Automate | lowcodeflows op M365 | Afhankelijk van M365; datasoevereiniteit is de vraag van de koper, geen productrij. |
| Kissflow | workflowbouwer | Alleen SaaS. |
| Zendesk, Freshservice, TOPdesk, HaloITSM, InvGate, TeamDynamix, ALVAO | ITSM en helpdesk | SaaS of gesloten; op de kandidatenlijst van het register, niet beoordeeld. |

## 2. Featurematrix

De indeling hieronder (MVP, V1, Enterprise) is geschreven vóór het doorlopen en blijft staan als de eigen kaart van het product van zijn reikwijdte. Het is geen vergelijking. De bouwvolgorde die de vergelijking opleverde, is de [vijf om eerst te bouwen](../research/competitor-parity-2026-09.md#the-five-to-build-first) uit het gap register en de OpenSpec-paraplu.

### Zaakbeheer

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Zaak-CRUD met levenscyclus | **MVP** | Kernentiteit |
| Zakenlijst met zoeken, sorteren, filters | **MVP** | Navigatie |
| Detailweergave van de zaak met tijdlijn | **MVP** | Cruciaal UX-patroon |
| Visualisatie van de statustijdlijn op het zaakdetail | **MVP** | Visuele voortgang met doorlopen, huidige en toekomstige statussen |
| Aftelling tot de termijn van de zaak (resterende dagen / dagen te laat) | **MVP** | Urgentie in één oogopslag |
| Snelle statuswijziging vanuit de zakenlijst | **MVP** | Gangbaar patroon: status wijzigen zonder het detail te openen |
| Zaaktypesysteem (configureerbaar) | **V1** | Flexibele zaakdefinities |
| Deelzaken (hoofd- en deelzaak) | **V1** | Complexe zaakstructuren |
| Checklist voor volledigheid van documenten (zaakdetail) | **V1** | Toont welke verplichte documenten aanwezig zijn en welke ontbreken |
| Indicator voor volledigheid van kenmerken | **V1** | Percentage ingevulde verplichte eigen velden |
| Indicator voor dagen in de huidige status | **V1** | Toont hoe lang een zaak al in de huidige fase zit |
| Zaaksjablonen | **V1** | Gestandaardiseerd zaken aanmaken |
| Zaken klonen | **V1** | Efficiëntie bij vergelijkbare zaken |
| Configureerbare statusworkflows per type | **Enterprise** | Levenscycli per organisatie |
| CMMN-runtime (sentries, entry/exit-criteria) | **Enterprise** | Geavanceerde zaakautomatisering |
| Bulkbewerkingen op zaken | **Enterprise** | Werken op schaal |

### Taakbeheer

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Taak-CRUD gekoppeld aan zaken | **MVP** | Kern van werk volgen |
| Takenlijst met statusfilters | **MVP** | Overzicht van de workflow |
| Taken toewijzen aan gebruikers | **MVP** | Werk verdelen |
| Uiterste datums en prioriteiten van taken | **MVP** | Tijdbeheer |
| Takenchecklist (subitems) | **V1** | Gedetailleerde opdeling van werk |
| Taakafhankelijkheden (geblokkeerd door) | **V1** | Werk in volgorde zetten |
| Kanbanbord voor taken | **V1** | Visueel taakbeheer |
| Taaksjablonen per zaaktype | **V1** | Gestandaardiseerde workflows |
| Automatisch taken aanmaken bij statuswijziging | **Enterprise** | Workflowautomatisering |
| Dashboard voor werkdruk (taken per gebruiker) | **Enterprise** | Zicht voor het management |

### Status en levenscyclus

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Status volgen (huidige fase) | **MVP** | Kernlevenscyclus |
| Statushistorie (audittrail) | **MVP** | Verantwoording |
| Configureerbare statustypen | **V1** | Fasen per organisatie |
| Meldingen bij statuswijziging | **V1** | Directe terugkoppeling |
| Toegangsbeheer op basis van status | **Enterprise** | Rechten per fase |
| SLA volgen (tijd in status) | **Enterprise** | Kwaliteit van dienstverlening |

### Rollen en betrokkenen

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Behandelaar aan zaak toewijzen | **MVP** | Basistoewijzing |
| Roltypen (initiatiefnemer, behandelaar, adviseur) | **MVP** | CMMN-rolmodel |
| Meerdere betrokkenen per zaak | **V1** | Samenwerken in een team |
| Rolgebaseerde rechten per zaak | **V1** | Toegangsbeheer |
| Regels voor automatische roltoewijzing | **Enterprise** | Werken op schaal |
| Ondersteuning voor externe betrokkenen | **Enterprise** | Zaken over organisaties heen |

### Resultaten en besluiten

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Zaakresultaat vastleggen | **MVP** | Zaak afsluiten |
| Besluit-CRUD gekoppeld aan zaken | **V1** | Formele besluiten volgen |
| Besluit met ingangs- en vervaldatum | **V1** | Wettelijke geldigheidsperioden |
| Resultaattypen (configureerbaar) | **V1** | Classificatie |
| Besluitsjablonen | **Enterprise** | Gestandaardiseerde besluiten |
| DMN-beslistabellen | **Enterprise** | Geautomatiseerde beslislogica |

### Zaaktypesysteem

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Zaaktype-CRUD (beheer) | **MVP** | Kern van de gedragsconfiguratie |
| Zaaktype bepaalt toegestane statussen | **MVP** | Statuslevenscyclus per type |
| Zaaktype bepaalt behandeltermijn | **MVP** | Automatische termijnberekening |
| Levenscyclus concept/gepubliceerd van het zaaktype | **MVP** | Veilige configuratiewijzigingen |
| Geldigheidsperioden van het zaaktype (validFrom/validUntil) | **MVP** | Versiebeheer |
| Zaaktype bepaalt toegestane rollen | **V1** | Rolbeperking per type |
| Zaaktype bepaalt resultaattypen (met archiefregels) | **V1** | Classificatie van uitkomsten |
| Definities van eigen kenmerken per zaaktype | **V1** | Velden per organisatie |
| Verplichte documenten per status in het zaaktype | **V1** | Compliancecontroles |
| Definities van besluittypen in het zaaktype | **V1** | Classificatie van besluiten |
| Standaardwaarden voor vertrouwelijkheid per zaaktype | **V1** | Beveiligingsstandaarden |
| Regels voor opschorten en verlengen per zaaktype | **V1** | Termijnbeheer |
| Beperkingen op deelzaaktypen per zaaktype | **Enterprise** | Hiërarchische controle |
| Versieketens van zaaktypen | **Enterprise** | Controleerbare evolutie van typen |
| Zaaktypen importeren en exporteren | **Enterprise** | Typen delen tussen instanties |

### Mijn werk (werkvoorraad)

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Persoonlijke werkvoorraad (mijn zaken, mijn taken) | **MVP** | Essentieel voor productiviteit |
| Sorteren op prioriteit en uiterste datum/termijn | **MVP** | Prioriteren van taken |
| Filteren op entiteitstype (zaken, taken) | **MVP** | Gerichte weergaven |
| Achterstallige items markeren | **MVP** | Proactief beheer |
| Werkvoorraad over apps heen (inclusief leads/verzoeken uit Pipelinq) | **V1** | Eén werkvoorraad |
| Analyse van werkdruk (items per gebruiker) | **Enterprise** | Zicht voor het management |

### Beheerinstellingen

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Beheerinstellingenpagina in Nextcloud | **MVP** | Appconfiguratie |
| Beheerscherm voor zaaktypen | **MVP** | Kernconfiguratie |
| Beheer van statustypen per zaaktype | **MVP** | Configuratie van de levenscyclus |
| Standaardzaaktype kiezen | **MVP** | Werkt direct na installatie |
| Beheer van resultaattypen per zaaktype | **V1** | Configuratie van uitkomsten |
| Beheer van roltypen per zaaktype | **V1** | Configuratie van rollen |
| Beheer van kenmerkdefinities | **V1** | Configuratie van eigen velden |
| Beheer van documenttypen | **V1** | Configuratie van documentvereisten |
| Beheer van besluittypen | **V1** | Configuratie van besluiten |
| Zichtbaarheid per vertrouwelijkheidsniveau | **Enterprise** | Aanpassen van beveiliging |

### Communicatie en samenwerking

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Interne notities op zaken (ICommentsManager) | **MVP** | Basis van samenwerken |
| Gedeelde zaakweergaven (toegang voor meerdere gebruikers) | **MVP** | Zaakbeheer in een team |
| Talk-integratie (chat per zaak, IBroker) | **V1** | Overleg in realtime |
| Agenda-integratie (termijnen, IManager) | **V1** | Zicht op termijnen |
| Activiteitenstroom (zaakgebeurtenissen, IManager) | **V1** | Eén tijdlijn |
| Meldingen (toewijzing, status, termijn) | **V1** | Directe terugkoppeling |
| Gebruikers vermelden in notities | **V1** | Samenwerken in een team |
| E-mailmeldingen bij zaakupdates | **V1** | Externe communicatie |
| E-mailsjablonen per zaaktype | **Enterprise** | Gestandaardiseerde correspondentie |

### Documentbeheer

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Bijlagen bij zaken (IRootFolder) | **V1** | Documentbeheer |
| Gedeelde map per zaak (Files) | **V1** | Zaakdossier |
| Documenten categoriseren | **V1** | Classificatie |
| Versiebeheer van documenten (via Nextcloud) | **V1** | Audittrail |
| Documentsjablonen per zaaktype | **Enterprise** | Gestandaardiseerde documenten |
| Integratie met digitale handtekening | **Enterprise** | Rechtsgeldigheid |

### Rapportage en analyse

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Dashboard met zaakaantallen en statusoverzicht | **MVP** | Zicht in één oogopslag |
| Grafiek met verdeling van zaakstatussen | **MVP** | Visueel overzicht |
| Export van lijst/tabel (CSV) | **V1** | Overdraagbaarheid van data |
| KPI-dashboard (gemiddelde doorlooptijd, open zaken) | **V1** | Zicht voor het management |
| Grafiek per zaaktype | **V1** | Verdeling van open zaken per type |
| Gemiddelde doorlooptijd per zaaktype | **V1** | Prestatiemaat per type |
| Waarschuwingen voor achterstallige zaken | **V1** | Proactief beheer |
| SLA-nalevingsmeter (% zaken binnen termijn) | **Enterprise** | Kwaliteit van dienstverlening volgen |
| Prestaties per zaaktype vergelijken | **Enterprise** | Gemiddelde tijd en afrondingspercentages vergelijken |
| Heatmap van werkdruk per behandelaar | **Enterprise** | Verdeling van zaken over behandelaars zichtbaar maken |
| Eigen rapportbouwer | **Enterprise** | Flexibele analyse |
| Trendanalyse (zaakvolume over tijd) | **Enterprise** | Strategische planning |

### Beveiliging en compliance

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| RBAC via OpenRegister | **MVP** | Toegangsbeheer |
| Volledige audittrail (wie wat wanneer wijzigde) | **MVP** | Verantwoording |
| WCAG AA-conformiteit | **MVP** | Eis van de overheid |
| Vertrouwelijkheidsniveaus op zaken | **V1** | Omgaan met gevoelige zaken |
| AVG-gegevensexport (recht op inzage) | **V1** | EU-compliance |
| AVG-gegevensverwijdering (recht op vergetelheid) | **V1** | EU-compliance |
| Theming met NL Design System | **V1** | Visuele compliance voor de overheid |
| Bewaarbeleid | **Enterprise** | Compliance automatiseren |
| Archiefbeheer (archiefwet) | **Enterprise** | Nederlandse archiefwet |
| Toegangsbeheer per veld | **Enterprise** | Bescherming van gevoelige data |

### Integratie

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Pipelinq-brug (van verzoek naar zaak) | **V1** | Workflow van CRM naar zaak |
| Mapping op de ZGW Zaken API | **V1** | Interoperabiliteit met de Nederlandse overheid |
| Mapping op de ZGW Besluiten API | **V1** | Interoperabiliteit voor Nederlandse besluiten |
| Mapping op de ZGW Catalogi API | **V1** | Interoperabiliteit voor de Nederlandse typecatalogus |
| Externe REST API | **V1** | OpenRegister levert die |
| Automatisering met Nextcloud Flows | **Enterprise** | Lowcodetriggers |
| Ondersteuning voor webhooks | **Enterprise** | Externe integratie |
| Gefedereerd zaken delen | **Enterprise** | Zaken over organisaties heen |

### Aanpassing

| Feature | Niveau | Onderbouwing |
|---------|------|---------------|
| Configureerbare lijstkolommen | **V1** | Flexibele UI |
| Eigen velden per zaaktype (OpenRegister-schema) | **V1** | Behoeften per organisatie |
| Opgeslagen weergaven/filters | **V1** | Productiviteit van gebruikers |
| Eigen dashboards | **Enterprise** | Gepersonaliseerde weergaven |
| Openbaar intakeformulier (voor inwoners) | **Enterprise** | Zaken van buiten indienen |
| Workflowontwerper (visueel) | **Enterprise** | Automatisering ingericht door beheerders |

