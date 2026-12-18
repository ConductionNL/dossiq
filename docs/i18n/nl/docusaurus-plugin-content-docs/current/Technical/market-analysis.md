# Marktanalyse

Deze pagina zet dossiq af tegen de systemen die een gemeente of een mkb-bedrijf anders zou kopen. De eerste versie is geschreven voordat er één concurrent was geïnstalleerd, en dat was te merken: elke landschapstabel was een verzameling claims van featurepagina's. Sinds september 2026 zijn de getallen op deze pagina gemeten. In het pariteitsregister staan dertig kolommen, waarvan zesentwintig geïnstalleerd en doorlopen, en elke score hieronder is een aantal `yes` op de 180 domeinneutrale rijen, volgens register v10.1 en gap register v4.1 (2026-09-14). De methode, de telregel, de wettelijke splitsing en de volledige ranglijst staan op [concurrentiepariteit, september 2026](../research/competitor-parity-2026-09.md); de links achter elke cel staan op [bronnen over concurrenten](../research/competitor-sources.md). Een tweede ronde vroeg wat deze systemen hebben waar onze lijst nooit naar vroeg, en die staat op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md).

## Samenvatting

Zaakbeheer is coördinatie: werk volgen, het toewijzen, termijnen halen, documenten beheren en besluiten vastleggen. Nextcloud levert al taken, bestanden, chat, agenda en activiteit, en dossiq regisseert die in plaats van ze opnieuw te bouwen. Dat is nog steeds de positionering, en het doorlopen bevestigde het deel ervan dat meetbaar is: Deck, een kanbanbord op dezelfde host, haalt zeven van de 23 documentrijen dankzij één feit, namelijk dat een bijlage een bestand in Files is, en dossiq krijgt er zes daarvan op dezelfde host voor dezelfde prijs.

Wat het doorlopen weerlegde, is de claim dat niets anders deze ruimte bezet. OpenCase, een Deens gemeentelijk zaaksysteem op Nextcloud, scoort 58 van 180. Twee forks van een Duitse servicedesk, OTOBO en Znuny, en de projectmodule van een Belgisch ERP, Odoo, scoren 78, 73 en 78 tegen 71 voor dossiq. Frappe Helpdesk passeert ons met één rij, 72. dossiq staat zevende van zesentwintig doorlopen kolommen op de vergelijkbare helft, in de eigen familie achter xxllnc Zaken met 125 en GZAC met 82. Waar dossiq voorop loopt, is waar de wet zit: 6 van 7 besluitrijen, 8 van 10 termijnrijen en 13 wettelijke `yes`-antwoorden die geen enkel niet-Nederlands systeem ook maar één keer scoort.

## Wat er sinds juli is veranderd

De claims die deze pagina vóór het doorlopen deed, en wat het corpus vond. Rijen verwijzen naar `procest/…`-bestanden in `ConductionNL/market-intelligence`, of naar het gap register in `procest/_gaps/`.

| wat de pagina zei | wat er gemeten is | vervangen door |
|---|---|---|
| "Er bestaat geen oplossing voor zaakbeheer in Nextcloud." | OpenCase 1.1.0 (Lamotech) is een gemeentelijk zaaksysteem op Nextcloud, doorlopen in ronde 2: 62 yes van 206, 58 van 180. Deck scoort 37 van 180 (`_round4/compare/eighteen-system-tally.md`). | De tabel van het Nextcloud-ecosysteem hieronder, met beide kolommen. |
| "Nextcloud Deck: kanbanbord voor taken, geen zaakbeheer." | Gemeten op 37 van 180, gelijk met Kanboard, en de eerste niet-Nederlandse kolom die zeven documentrijen haalt, allemaal van Nextcloud (`nextcloud-deck/round4/open-core.md`). Batch 12 vond er nog twee die zeven en acht halen met een eigen documentbeheer, Tuleap CE en Huly. Een kaart is geen zaak, en dat zijn elf eerlijke `no`-antwoorden. | Dezelfde tabel. |
| "Jira Service Management: ontwikkelaarsvriendelijke ITSM, geen zaakbeheer." | Beoordeeld op basis van de documentatie op 83 van 180, boven elke doorlopen niet-Nederlandse kolom, ingedeeld als `documented, not driven` en afgedrukt als bovengrens (`_round4/compare/findings-batch8.md`). | De tabel van de issue- en ticketfamilie. |
| Redmine als de opensourcevergelijking die een koper noemt. | Een koper die dossiq met "Redmine" vergelijkt, krijgt heel waarschijnlijk Easy Redmine 16.0 te zien, op basis van documenten beoordeeld op 86 van 180. De kern is Redmine onder GPL-2.0; alles wat Easy schreef, staat ernaast onder een commerciële licentie die de cloudkoper misschien niet eens leest (`_round4/compare/open-core-batch10.md`). | De tabel van de issue- en ticketfamilie, en de elfde opencorevorm. |
| "Valtimo/GZAC: propriëtaire kern (Ritense)." | De monorepo is openbaar onder EUPL-1.2 en is doorlopen: 86 van 206, 82 van 180. Slechts gedeeltelijk open core: twee gesloten gepubliceerde npm-pakketten in de releasebuild (`valtimo/round2/`). | De tabel van de Nederlandse overheid. |
| "OpenZaak: alleen een API, geen UI voor eindgebruikers." | OpenZaak zelf is niet doorlopen. De gemeentelijke frontend ervan, Dimpact ZAC, is gelezen: 69 yes, 61 partial, 76 no op 206, en ZAC heeft geen eigen data, dus 26 van de 76 missers verwijzen naar een externe component (`zac/round3/`). | De tabel van de Nederlandse overheid, met ZAC als kolom en de bijbehorende kanttekening. |
| "Geen stroom van CRM naar zaak: geen concurrent zet een verzoek van huis uit om in een zaak met een ingebouwde CRM." | Rij 1.3, een zaak aanmaken vanuit een contactrecord: xxllnc Zaken `yes`, dossiq `partial`, eigenaar dossiq (`_gaps/gap-register.md`). Odoo deelt de top van het niet-Nederlandse corpus vanuit een platform waarvan de CRM in dezelfde boom zit. | Ingetrokken. De rij is een gap van dossiq. |
| "Gefedereerde zaken over organisaties heen: geen zaaksysteem heeft dit. Alleen Dossiq kan zaakgegevens tussen organisaties delen." | Nooit gemeten als matrixrij. | Ingetrokken als overtreffende trap; hieronder behouden als ontwerpclaim, gemarkeerd als ongemeten. |
| "Termijnen die van huis uit in de agenda staan" als voordeel. | De termijnengine is het grootste gemeten defect: 30,4% van de termijnen die dossiq opslaat, valt op een zaterdag, zondag of Nederlandse feestdag, en niets schuift ze door naar de volgende werkdag zoals de Algemene termijnenwet vereist (`_round4/compare/deadline-engines.md`). OpenProject heeft de beste engine van het corpus. | De risicotabel, eerste rij. |
| "Talk-ruimtes per zaak: geen BPM-engine heeft dit." | Niet gemeten. Wat ronde 2 wel mat: geen concurrent neemt een ander product op in de zaakpagina, wat dossiq doet met mail, afspraken, besluiten en uren als leaf-tabbladen (`_round2/compare/M3-integrations.md`). | Vervangen door de gemeten zin. |
| "Zware installatie: BPM-engines vereisen Java/Spring-stacks." | De vier niet-Nederlandse systemen boven dossiq zijn Perl (OTOBO, Znuny), Python (Odoo) en Python op een lowcodeframework (Frappe Helpdesk). Het gewicht van de installatie besliste niets in de ranglijst. | Uit de gaptabel geschrapt. |
| "~40-50% infrastructuur gratis." | Een ongemeten percentage. De gemeten versie is de zeven documentrijen van Deck via Files, waarvan dossiq er zes op dezelfde host krijgt (`_round4/compare/fourteen-system-tally.md`). | De gemeten zin. |
| Risico: "Featuregat tegenover enterprise-BPM: hoog." | Camunda en Flowable zijn nooit doorlopen. Het gemeten risico ligt elders: twee helpdeskforks en de projectmodule van een ERP scoren hoger dan dossiq op de vergelijkbare helft, en dossiq is de enige `no` in het register op volgers (13.18). | De risicotabel. |
| Enterprise-SaaS-prijzen per gebruiker per maand. | Niet-geverifieerde marketingcijfers. ServiceNow staat als `docs only` in het register en is nooit beoordeeld; Monday.com, Power Automate en Kissflow staan helemaal niet in het register. | Verwijderd. |

Eén claim die deze pagina nooit deed, maar een koper wel. Een dieptestudie las wat een kenmerk werkelijk kan, 54 mogelijkheden over elf systemen en dossiq, en dossiq komt als elfde van twaalf uit. xxllnc Zaken scoort 43, Valtimo 34 en Dimpact ZAC met OpenZaak Catalogi erachter 33, tegen 21 voor dossiq. De achterstand is geconcentreerd en niet verspreid: dossiq scoort nul `yes` op de dertien veldtypen, de helft waar een demo uit bestaat, en is alleen concurrerend op de structuur van het zaaktype, de helft die het ZGW-model ons gaf. De ranglijst, de vier groepen en de tweede lezer die ZAC, Valtimo en OpenCase opnieuw telde, staan op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md), uit `_round4/discovery/casetype-configurability.md`.

Wat de verkenningsronde openliet, heeft Ruben op 2026-09-14 gesloten. Er zijn tweeëntwintig besluiten genomen, en zes wijken af van wat het bestand aanbeval: alle vijf geparkeerde kandidaten weer oppakken, de promotiedrempel leggen bij relevantie in plaats van bij het aantal systemen dat de rij haalt, het archiveringsproces in openregister plaatsen in plaats van in filinq, de bestaande soft delete van openregister gebruiken in plaats van een nieuwe prullenbakstatus, het mailaccount aan Nextcloud Mail geven in plaats van aan integriq, en de twintig `not`-kandidaten opnieuw beoordelen met een mkb-bril, omdat het product een brede markt bedient, mkb inbegrepen. Elk besluit en de onderbouwing staan op [concurrentieverkenning, september 2026](../research/competitor-discovery-2026-09.md).

Twee claims uit de uitwerking van juli die het register ook corrigeerde: "Versiebeheer van zaaktypen" stond als opgeleverd gemarkeerd, en de matrix leest alleen een versieketen op `workflowTemplate` (rij 2.3, door de herlezing teruggebracht tot S); "Delegatie / vervanging & waarneming" stond als opgeleverd gemarkeerd, en de registratie bestaat, terwijl de lijsthelft nergens wordt aangeroepen (rij 13.17). Beide staan in de [herlezing](../research/competitor-gap-re-read-2026-09-13.md) en in de [OpenSpec-paraplu](https://github.com/ConductionNL/dossiq/pull/2643).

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

## 3. Gapanalyse

Elke regel hier noemt een rij of een bestand. De volledige tabel per gebied staat op de [resultaatpagina](../research/competitor-parity-2026-09.md#the-shape-per-area).

### Wat concurrenten goed doen, gemeten

- **xxllnc Zaken** staat bovenaan in elk gebied waar een Nederlandse koper als eerste naar vraagt: documenten 18 van 23, partijen 11 van 13, zoeken 10 van 12, intake 9 van 13.
- **GZAC** wint configuratie, 18 van 24, en taken, 14 van 19, op zijn BPMN-engine.
- **OTOBO en Znuny** leveren een procesengine, een ACL-engine, eigen velden, negen werkkalenders, een generieke interface en een klantportaal, en scoren 8 van 12 op zoeken en 7 van 10 op rapportage. Geen van hun leverancierspakketten is geprijsd.
- **Odoo** haalt 78 zonder zaaknummer, termijnengine of documentmodel, dankzij het platform onder de projectmodule: één chatter, één automatiseringsengine, één laag met recordregels, één formulierbouwer en getypeerde kenmerken per project.
- **OpenProject** heeft de beste termijnengine van het corpus: een werkdagcalculator die in 1.675 berekeningen 0 keer een niet-werkdag teruggaf, en de enige die bestaande termijnen opnieuw berekent als de kalender verandert, met de reden in de historie.
- **Redmine** wint nog altijd ruim op veldrechten per rol en zaakstatus, en berekent de datums van een afhankelijke taak opnieuw als een voorganger uitloopt.
- **Deck** haalt zeven documentrijen omdat een bijlage een bestand in Files is.

### Wat ze missen, gemeten

| gap | bewijs |
|---|---|
| Besluiten | Hooguit 1 van 7 in elke niet-Nederlandse kolom, tweeëntwintig doorlopen en vier op documentatie, en 0 in vierentwintig van de zesentwintig. De ene rij die Tuleap en Huly halen, is een uitkomstenlijst per type. Het besluitobject dat er nog het dichtst bij komt, is `MeetingOutcome` van OpenProject met een soort `decision` en zonder goedkeurder, quorum, nummer, ingangsdatum of publicatie. |
| Nederlandse wettelijke rijen | 26 rijen, zesentwintig niet-Nederlandse systemen, 676 cellen, nul `yes`. Elke catalogus is op naam doorzocht: 0 apps voor ZGW, en geen van de zeven namen op de 1.434 pagina's van Easy8. |
| Documenten | Het zwakste gebied van het hele niet-Nederlandse corpus, met één uitzondering. Znuny en GitLab delen twee `yes`-antwoorden over 46 documentrijen; Kanboard en Vikunja net zo; Frappe Helpdesk, Request Tracker, Gitea en Taiga scoren er elk één van 23. Huly scoort 8 en Tuleap 7, allebei dankzij een eigen documentbeheer. |
| Pasen | Niets in zesentwintig niet-Nederlandse kolommen berekent het. Frappe Helpdesk en Request Tracker waren het op een Nederlands jaar tot op de minuut eens en lieten allebei een termijn in 2027 op Tweede Paasdag vallen. dossiq berekent het, in `lib/Service/WorkingDayCalculator.php`. |
| De editie die je kunt uitrollen | Rij 11.27, in behandeling. Veertien opencorevormen in het corpus; dossiq haalt de rij omdat er geen betaalde helft is. |
| Lijsten met achterstallige zaken | OpenCase en GZAC kunnen helemaal geen achterstallige zaken tonen. |

### Waar dossiq achterloopt, gemeten

| rij | wat | wie het haalt |
|---|---|---|
| 13.18 | Volgers op een zaak, los van de toegewezen persoon | Acht van acht niet-Nederlandse systemen in de lezing van het register; dossiq is de enige `no` in het register. |
| 6.15 | Intern of openbaar per tijdlijnitem | Zeven van acht; het portaal voor inwoners kan geen tijdlijn tonen totdat elk item zegt aan welke kant van de balie het staat. |
| 8.11, 8.12, 8.17 | Een beheerde werkkalender, het doorschuiven volgens de Atw, opnieuw berekenen bij een wijziging | 30,4% van de opgeslagen termijnen valt op een niet-werkdag. |
| 2.4 | Een zaak met één klik naar je toe trekken | Alle drie de Nederlandse concurrenten. |
| Q10.14 | Een geweigerde schrijfactie antwoordt met een status | 47 `catch (\Throwable)`-plekken in 37 bestanden onder `lib/Service/` geven `null` of `[]` terug. |
| 13.17 | Werk bij vervanging komt in Mijn werk terecht | `fetchSubstitutedWork()` wordt nergens aangeroepen. |
| 13.23 | Een recht op een hoofdzaak geldt ook voor de deelzaken | Vikunja, gemeten tot drie niveaus diep; `CaseAccessGuard.php` leest `parentCase` nooit. |
| 6.20 | Uitgaande webhooks zijn ondertekend | Vikunja; dossiq controleert inkomende handtekeningen en ondertekent niets wat uitgaat. |
| 3.22 | Een fase heeft een capaciteit en weigert werk daarboven | Vikunja met een 412; geen enkel Nederlands systeem in het corpus. Taiga slaat een WIP-limiet op en handhaaft die alleen in een CSS-klasse. |
| 8.22 | Elk schrijfpad naar een datumveld is het eens, en er wordt één datum getoond | Taiga, waarvan `due_date` een datum is en geen tijdstempel. Negen controllers van dossiq kunnen een zaakdatum zetten en de enige normalisator is privé voor één aanroeper. |
| 8.23 | De termijnengine leest de kalender die de organisatie beheert | Nog niemand. dossiq is `partial`: 37 bestanden onder `lib/` rekenen met datums en vijf roepen `WorkingDayCalculator` aan, terwijl drie van de rest volgens hun naam termijnpaden zijn. |
| secties 4, 9, 3, 11 | Documenten 7 van 23, zoeken 4 van 12, taken 6 van 19, configuratie 9 van 24 | xxllnc, GZAC, OTOBO, Odoo. |

Het gap register zet deze en de rest om in **161 gaps** met elk één eigenaar, 34 bij dossiq en 69 bij openregister. 152 ervan noemen de OpenSpec-change die ze draagt, verdeeld over 85 changes in negen repositories, en de negen die dat niet doen, zeggen elk waarom: twee bewuste nee's op Microsoft-integratie, nog twee op openregister, vier platformfeiten die bij Nextcloud horen, en één voorstel dat wacht op een doorlopen `yes`. De [resultaatpagina](../research/competitor-parity-2026-09.md#the-gap-register-counted-by-owner) heeft de aantallen per eigenaar, en de paraplu de changes van dossiq, [eerst 33](https://github.com/ConductionNL/dossiq/pull/2643) en [nog vijf](https://github.com/ConductionNL/dossiq/pull/2684).

Tot nu toe zijn er twaalf pull requests gemerged: dossiq [#2719](https://github.com/ConductionNL/dossiq/pull/2719), [#2721](https://github.com/ConductionNL/dossiq/pull/2721), [#2723](https://github.com/ConductionNL/dossiq/pull/2723), [#2729](https://github.com/ConductionNL/dossiq/pull/2729), [#2732](https://github.com/ConductionNL/dossiq/pull/2732), [#2744](https://github.com/ConductionNL/dossiq/pull/2744), [#2746](https://github.com/ConductionNL/dossiq/pull/2746) en [#2748](https://github.com/ConductionNL/dossiq/pull/2748); openregister [#3707](https://github.com/ConductionNL/openregister/pull/3707), [#3711](https://github.com/ConductionNL/openregister/pull/3711) en [#3714](https://github.com/ConductionNL/openregister/pull/3714); portaliq [#551](https://github.com/ConductionNL/portaliq/pull/551). Er zijn nog dertien lanes onderweg en geen daarvan is gemerged.

### Voordelen van Nextcloud, gemeten en ongemeten

| mogelijkheid | stand |
|---|---|
| Leaf-tabbladen van andere apps binnen de zaakpagina (mail, afspraken, besluiten, uren) | Gemeten in ronde 2: geen concurrent neemt een ander product op in de zaakpagina. |
| Documentmogelijkheden via Files (versies, verlopende shares, vergrendeling, prullenbak, voorbeeldweergave, bestandsbeheer) | Gemeten via Deck: zes rijen die dossiq op dezelfde host krijgt; rij 4.23 zegt welke al volgen. |
| Een zaak aanmaken in vier klikken | Gemeten: vijftien in xxllnc Zaken, twaalf in GZAC. |
| De kalender als OpenRegister-schema, met berekening van Pasen | Gemeten tegen zesentwintig niet-Nederlandse kolommen. Drie van de eigen termijnpaden van dossiq roepen hem niet aan; dat is voorgestelde rij 8.23. |
| Gefedereerde zaken over organisaties heen | Ontwerpclaim, geen matrixrij. Ongemeten. |
| Talk-ruimte per zaak, air-gapped installatie, hergebruik van data tussen apps op OpenRegister | Ontwerpclaims. Ongemeten. |

## 4. Strategische positionering

### Positioneringsverklaring

**dossiq is zaakbeheer dat leeft waar je team al werkt.** Ingebouwd in Nextcloud maakt het van de werkruimte die je al hebt een zaaksysteem, met bestanden, agenda, chat en activiteit al gekoppeld.

### Onderscheidend vermogen

1. **De wet, gemeten.** 13 wettelijke `yes`-antwoorden, 6 van 7 besluitrijen en 8 van 10 termijnrijen die geen enkele helpdesk, bord of forge scoort. Dat is de helft van de matrix waar een Nederlandse koper niet zonder kan, en de helft die de vergelijkbare score bewust weglaat.
2. **Hefboom van het platform.** Documenten, tabbladen van andere apps en het bestandsbeheer komen van de host; Deck bewees dat de documentrijen dat doen, en dossiq krijgt ze voor dezelfde prijs.
3. **Niets achtergehouden.** Geen betaalde editie, geen sleutel, geen poort: rij 11.27, in behandeling, wordt gehaald op een grep met nul treffers, wat twee van de drie systemen boven dossiq buiten de Nederlandse familie niet zonder voetnoot kunnen zeggen.

### Doelsegmenten

| segment | waarom dossiq | wat ze anders zouden gebruiken, gemeten waar dat kon |
|---|---|---|
| Kleine gemeenten | Eenvoudig, betaalbaar, voldoet aan Nederlandse eisen | Spreadsheets en gedeelde schijven, of xxllnc Zaken met 125 van 180 |
| Overheidsteams | Klaar voor ZGW, soeverein, NL Design | Open Zaak met ZAC, dat zelf geen data heeft |
| Bedrijfsvoering in het mkb | Licht, op de werkruimte die ze al hebben | Odoo met 78, OTOBO of Znuny met 78 en 73, Frappe Helpdesk met 72 |
| Ngo's en non-profits | Gratis, self-hosted, samenwerking voorop | Kanboard of Vikunja met 37 en 35 |

### Risico's, gemeten

| risico | bewijs | mitigatie |
|---|---|---|
| Wettelijke termijnen vallen op niet-werkdagen | 30,4% van de opgeslagen termijnen, `_round4/compare/deadline-engines.md`; het doorschuiven volgens de Atw ontbreekt | De eerste van de vijf om te bouwen: de beheerde werkkalender met doorschuiven en opnieuw berekenen, `terms-on-the-engine-calendar` en openregister `working-calendar-admin` |
| Niet-Nederlandse producten scoren hoger dan dossiq op de vergelijkbare helft | OTOBO 78, Odoo 78, Znuny 73 en Frappe Helpdesk 72 tegen 71; Easy Redmine 86 en JSM 83 als plafonds op basis van documentatie | Het gap register: 161 gaps, 103 daarvan van grootte S, 152 gedragen door een benoemde OpenSpec-change |
| Rijen die alleen dossiq niet haalt | 13.18 volgers, 6.15 intern of openbaar | De tweede en derde van de vijf om te bouwen |
| Weigeringen die eruitzien als afwezigheid | 47 plekken die vangen en null teruggeven | `refusals-carry-a-status`, de vierde van de vijf |
| Schema's geregistreerd vóór de feature | 27 schema's zonder enig oppervlak in de boom | `no-schema-without-a-surface`, een structurele test |
| Afhankelijkheid van OpenRegister | 69 van de 161 gaps, en 280 van de 636 kandidaten uit de verkenning, zijn eigendom van openregister, en elk daarvan wordt nu gedragen door een change | De [paraplu van openregister](https://github.com/ConductionNL/openregister/pull/3688) draagt ze; dossiq houdt van elk een helft |
| Documenten zijn het grootste gebiedsgat tegenover de Nederlandse concurrenten, en nu ook tegenover één niet-Nederlandse kolom | 7 van 23 tegen 18 voor xxllnc, 13 voor OpenCase en 8 voor Huly | `documents-on-the-case` en de Files-rijen die Deck al haalt op dezelfde host |

## 5. Aanbevolen featureset

De lijsten MVP, V1 en Enterprise hieronder zijn de eigen kaart van het product van zijn reikwijdte, geschreven vóór het doorlopen en voor de continuïteit bewaard. Lees voor wat je hierna bouwt de [vijf om eerst te bouwen](../research/competitor-parity-2026-09.md#the-five-to-build-first).

### MVP (27 features)

Vervang spreadsheets en informeel zaken volgen voor kleine teams. Zaaktypen sturen het gedrag vanaf dag één.

**Zaakbeheer**
1. Zaak-CRUD met levenscyclus
2. Zakenlijst met zoeken, sorteren, filters
3. Detailweergave van de zaak met tijdlijn
4. Visualisatie van de statustijdlijn op het zaakdetail
5. Aftelling tot de termijn van de zaak (resterende dagen / te laat)
6. Snelle statuswijziging vanuit de zakenlijst
7. Zaakresultaat vastleggen

**Zaaktypesysteem**
8. Zaaktype-CRUD (beheer)
9. Zaaktype bepaalt toegestane statussen (in volgorde)
10. Zaaktype bepaalt behandeltermijn (automatisch berekend)
11. Levenscyclus concept/gepubliceerd van het zaaktype
12. Geldigheidsperioden van het zaaktype

**Taakbeheer**
13. Taak-CRUD gekoppeld aan zaken
14. Takenlijst met statusfilters
15. Taken toewijzen aan gebruikers
16. Uiterste datums en prioriteiten van taken

**Rollen en status**
17. Behandelaar aan zaak toewijzen (rollen initiatiefnemer en behandelaar)
18. Status volgen met historie

**Mijn werk en dashboard**
19. Weergave Mijn werk (persoonlijke werkvoorraad: mijn zaken, mijn taken)
20. Achterstallige items markeren
21. Dashboard met aantallen en statusverdeling

**Beheerinstellingen**
22. Beheerinstellingenpagina in Nextcloud
23. Beheerscherm voor zaaktypen
24. Beheer van statustypen per zaaktype
25. Standaardzaaktype kiezen

**Platform**
26. RBAC via OpenRegister
27. Volledige audittrail, WCAG AA, Engelse/Nederlandse lokalisatie

### V1 (34 extra features)

Concurreren met Open Zaak plus een frontend voor overheidsteams.

**Uitbreidingen van het zaaktype**
28. Zaaktype bepaalt toegestane rollen
29. Zaaktype bepaalt resultaattypen (met archiefregels)
30. Definities van eigen kenmerken per zaaktype
31. Verplichte documenten per status in het zaaktype
32. Definities van besluittypen in het zaaktype
33. Standaardwaarden voor vertrouwelijkheid per zaaktype
34. Regels voor opschorten en verlengen per zaaktype

**Zaakbeheer**
35. Deelzaken (hoofd- en deelzaak)
36. Checklist voor volledigheid van documenten (verplicht tegenover aanwezig)
37. Indicator voor volledigheid van kenmerken (% ingevulde verplichte velden)
38. Indicator voor dagen in de huidige status
39. Zaaksjablonen
40. Vertrouwelijkheidsniveaus op zaken

**Taakbeheer**
41. Takenchecklist en afhankelijkheden
42. Kanbanbord voor taken
43. Taaksjablonen per zaaktype

**Besluiten**
44. Besluit-CRUD met ingangs- en vervaldatum

**Beheerinstellingen**
45. Beheer van resultaattypen per zaaktype
46. Beheer van roltypen per zaaktype
47. Beheer van kenmerk-, document- en besluittypen

**Rapportage**
48. Grafiek per zaaktype (dashboard)
49. Gemiddelde doorlooptijd per zaaktype

**Samenwerking**
50. Talk-integratie (chat per zaak)
51. Agenda-integratie (termijnen in de agenda)
52. Publiceren in de activiteitenstroom
53. Meldingen bij statuswijziging
54. Bijlagen en gedeelde mappen

**Integratie**
55. Pipelinq-brug (van verzoek naar zaak)
56. Mapping op de ZGW API (Zaken, Besluiten, Catalogi)
57. Mijn werk over apps heen (inclusief leads/verzoeken uit Pipelinq)

**Compliance en UX**
58. AVG-export + verwijdering
59. Theming met NL Design System
60. Opgeslagen weergaven/filters
61. Configureerbare lijstkolommen

### Enterprise (21 extra features)

Grote gemeenten, meerdere organisaties en installaties met zware compliance-eisen.

62. Gefedereerd zaken delen
63. Beperkingen op deelzaaktypen per zaaktype
64. Versieketens van zaaktypen
65. Zaaktypen importeren en exporteren
66. CMMN-runtime (sentries, criteria)
67. Automatisering met Nextcloud Flows
68. Automatisch taken aanmaken bij statuswijziging
69. SLA-nalevingsmeter (% zaken binnen termijn)
70. Prestaties per zaaktype vergelijken
71. Heatmap van werkdruk per behandelaar
72. Analyse van werkdruk (items per gebruiker)
73. DMN-beslistabellen
74. Archiefbeheer (archiefwet)
75. Bewaarbeleid
76. Toegangsbeheer per veld
77. Ondersteuning voor webhooks
78. Openbaar intakeformulier
79. Documentsjablonen
80. Bulkbewerkingen op zaken
81. Workflowontwerper (visueel)
82. Eigen rapportbouwer
