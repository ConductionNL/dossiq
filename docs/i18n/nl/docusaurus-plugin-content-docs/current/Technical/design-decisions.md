# Dossiq: ontwerpreferenties en wireframes van het dashboard

## 1. Bronnen van ontwerpinspiratie

### Dashboard en startpagina
| Bron | URL / zoekopdracht | Belangrijkste patronen |
|--------|-------------|--------------|
| Dribbble | Zoek op "case management dashboard" | Widgets met aantallen zaken, verdeling over statussen, termijnbewaking |
| Pinterest | Zoek op "case management UX" | Meer dan 30 pins met dashboards voor overheid en juridisch werk |
| Dribbble | Zoek op "task management dashboard" | Taakborden, voortgangsbewaking, overzichten van werkdruk |
| ServiceNow | servicenow.com | Zaakdashboard voor grote organisaties met statustrechters en SLA-meters |
| Jira Service Mgmt | atlassian.com/jira/service-management | Wachtrijweergaven, SLA-bewaking, verdeling van werkdruk |

### Zaakworkflow en tijdlijn
| Bron | URL / zoekopdracht | Belangrijkste patronen |
|--------|-------------|--------------|
| Dribbble | Zoek op "case management workflow" | Tijdlijnen van statusvoortgang, stapsgewijze flows |
| Pinterest | Zoek op "workflow UI design" | Lineaire en vertakte visualisaties van workflows |
| Overheidsportalen | Patroon van MijnOverheid | Statustijdlijn met iconen, documentenchecklist per status |
| Flowable | flowable.com/platform | CMMN-visualisatie van zaken met mijlpalen |

### Kanban en taakbord
| Bron | URL / zoekopdracht | Belangrijkste patronen |
|--------|-------------|--------------|
| Nextcloud Deck | apps.nextcloud.com/apps/deck | Board/Stack/Card: de eigen kanban-UX van Nextcloud |
| Trello | trello.com | Minimale kaarten, duidelijke kolommen, soepel slepen en neerzetten |
| Dribbble | Zoek op "task board UI" | Taakkaarten met behandelaar, uiterste datum, prioriteit en zaakverwijzing |
| Asana | asana.com | Taakborden met meerdere weergaven (lijst, bord, tijdlijn) |

### Mijn werk en werkdruk
| Bron | URL / zoekopdracht | Belangrijkste patronen |
|--------|-------------|--------------|
| Jira "My Work" | atlassian.com/jira | Toegewezen issues gesorteerd op prioriteit, projectlabels |
| Asana "My Tasks" | asana.com | Secties vandaag, binnenkort en later, persoonlijk takenoverzicht |
| Monday.com | monday.com | Persoonlijke werkdruk met statuskleuren en termijnindicatoren |

---

## 2. Ontbrekende functies, gevonden in ontwerppatronen

Functies die nu niet in FEATURES.md staan, maar vaak voorkomen in dashboards en workflows voor zaakbeheer:

### Toevoegingen voor de MVP
| Functie | Bronpatroon | Onderbouwing |
|---------|--------------|---------------|
| Visualisatie van de statustijdlijn in de zaakdetails | MijnOverheid, ServiceNow | Visuele voortgangsindicator die laat zien welke statussen al gepasseerd zijn |
| Aftelling tot de termijn van een zaak (resterende dagen) | Alle tools voor zaakbeheer | Urgentie in één oogopslag: "nog 14 dagen" of "3 dagen te laat" |
| Snel de status wijzigen vanuit de lijstweergave | ServiceNow, Jira | Wijzig de status van een zaak zonder de detailpagina te openen |

### Toevoegingen voor V1
| Functie | Bronpatroon | Onderbouwing |
|---------|--------------|---------------|
| KPI gemiddelde doorlooptijd | ServiceNow, Valtimo | Dashboardmaatstaf: gemiddeld aantal dagen van start tot afronding per zaaktype |
| Grafiek met verdeling over zaaktypen | Overheidsdashboards | Taart- of staafdiagram met de verdeling van open zaken per type |
| Checklist voor volledigheid van documenten | MijnOverheid, ZAC | De zaakdetails tonen welke verplichte documenten aanwezig zijn en welke ontbreken |
| Indicator voor volledigheid van eigenschappen | Overheidsportalen | Toont per zaak het percentage ingevulde verplichte eigen velden |
| Dagen in de huidige status | ServiceNow, Jira | Indicator op de zaak die laat zien hoe lang die al in de huidige fase zit |
| Urgentiescore van een zaak | ServiceNow | Berekende score die prioriteit en nabijheid van de termijn combineert |
| Tijdlijn met de geschiedenis van statusovergangen | Flowable, Valtimo | Visuele tijdlijn van alle statuswijzigingen met tijdstippen en gebruikers |

### Toevoegingen voor Enterprise
| Functie | Bronpatroon | Onderbouwing |
|---------|--------------|---------------|
| Meter voor SLA-naleving | ServiceNow, Jira | Percentage zaken dat binnen de doorlooptijd blijft |
| Vergelijking van prestaties per zaaktype | Managementdashboards | Vergelijk gemiddelde doorlooptijd en afrondingspercentages tussen typen |
| Heatmap van werkdruk per behandelaar | Jira, Monday.com | Visualiseer de verdeling van zaken over behandelaars |
| Termijnvoorspelling en risicoanalyse | Zaaktools voor grote organisaties | Voorspel welke zaken bij het huidige tempo waarschijnlijk hun termijn missen |

---

## 3. Wireframes van het dashboard

### 3.1 Hoofddashboard (startpagina)

```
┌─────────────────────────────────────────────────────────────────────┐
│  DOSSIQ                                           [Search...] [+] │
├──────────┬──────────┬──────────┬──────────┬──────────┬──────────────┤
│ Dashboard│  Cases   │  Tasks   │ Decisions│  My Work │   Settings   │
├──────────┴──────────┴──────────┴──────────┴──────────┴──────────────┤
│                                                                     │
│  ┌─────────────┐ ┌─────────────┐ ┌─────────────┐ ┌─────────────┐  │
│  │ OPEN CASES  │ │  OVERDUE    │ │  COMPLETED  │ │   MY TASKS  │  │
│  │             │ │             │ │  THIS MONTH │ │             │  │
│  │     24      │ │      3      │ │     12      │ │      7      │  │
│  │  +3 today   │ │  ⚠ action!  │ │  avg 18 days│ │  2 due today│  │
│  └─────────────┘ └─────────────┘ └─────────────┘ └─────────────┘  │
│                                                                     │
│  ┌────────────────────────────────┐ ┌──────────────────────────┐   │
│  │ Cases by Status                │ │ Overdue Cases            │   │
│  │                                │ │                          │   │
│  │  ██████████████████████  8     │ │ 🔴 Case #2024-042       │   │
│  │  Ontvangen                     │ │   Omgevingsvergunning    │   │
│  │                                │ │   5 days overdue         │   │
│  │  ████████████████        6     │ │   Handler: Jan           │   │
│  │  In behandeling                │ │                          │   │
│  │                                │ │ 🔴 Case #2024-038       │   │
│  │  ████████████            5     │ │   Subsidieaanvraag       │   │
│  │  Besluitvorming                │ │   2 days overdue         │   │
│  │                                │ │   Handler: Maria         │   │
│  │  ██████████              3     │ │                          │   │
│  │  Bezwaar                       │ │ 🟡 Case #2024-045       │   │
│  │                                │ │   Klacht behandeling     │   │
│  │  ████                    2     │ │   Due tomorrow           │   │
│  │  Afgehandeld (today)           │ │   Handler: Pieter        │   │
│  └────────────────────────────────┘ │                          │   │
│                                      │ [View all overdue →]    │   │
│  ┌────────────────────────────────┐ └──────────────────────────┘   │
│  │ Cases by Type                  │                                │
│  │                                │ ┌──────────────────────────┐   │
│  │ Omgevingsvergunning  ████  10  │ │ Recent Activity          │   │
│  │ Subsidieaanvraag     ███    7  │ │                          │   │
│  │ Klacht               ██     4  │ │ • Case #042 status →     │   │
│  │ Melding              ██     3  │ │   "In behandeling"       │   │
│  └────────────────────────────────┘ │   by Jan · 10 min ago    │   │
│                                      │                          │   │
│  ┌────────────────────────────────┐ │ • Decision recorded on   │   │
│  │ My Work (Top 5)               │ │   Case #036 "Vergunning  │   │
│  │                                │ │   verleend": Maria      │   │
│  │ 🔴 Case #042 · Overdue 5d    │ │   1 hour ago             │   │
│  │    Omgevingsvergunning         │ │                          │   │
│  │                                │ │ • Task "Review docs"     │   │
│  │ ⚡ Task: Review documents     │ │   completed by Pieter    │   │
│  │    Case #045 · Due today       │ │   2 hours ago            │   │
│  │                                │ │                          │   │
│  │ ⚡ Case #048 · Due in 3 days  │ │ [View all activity →]    │   │
│  │    Subsidieaanvraag            │ └──────────────────────────┘   │
│  │                                │                                │
│  │ [View all my work →]          │                                │
│  └────────────────────────────────┘                                │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### 3.2 Lijstweergave van zaken

```
┌─────────────────────────────────────────────────────────────────────┐
│  DOSSIQ > Cases                               [+ New Case] [Filter]│
├──────────┬──────────┬──────────┬──────────┬──────────┬──────────────┤
│ Dashboard│  Cases   │  Tasks   │ Decisions│  My Work │   Settings   │
├──────────┴──────────┴──────────┴──────────┴──────────┴──────────────┤
│                                                                     │
│ Type: [All ▾]  Status: [Open ▾]  Handler: [All ▾]  [Search...]     │
│                                                                     │
│ ┌───┬──────────┬─────────────┬────────────┬─────────┬──────┬──────┐│
│ │   │ ID       │ Title       │ Type       │ Status  │Deadl.│Handl.││
│ ├───┼──────────┼─────────────┼────────────┼─────────┼──────┼──────┤│
│ │🔴│ 2024-042 │ Bouwverg.   │ Omgevings- │In behan.│Feb 20│ Jan  ││
│ │   │          │ Keizersgr.  │ vergunning │         │5d ovr│      ││
│ │🔴│ 2024-038 │ Subsidie    │ Subsidie-  │Besluit- │Feb 23│ Maria││
│ │   │          │ innovatie   │ aanvraag   │vorming  │2d ovr│      ││
│ │🟡│ 2024-045 │ Klacht over │ Klacht     │Ontvangen│Feb 26│Pieter││
│ │   │          │ buurman     │            │         │1 day │      ││
│ │  │ 2024-048 │ Subsidie    │ Subsidie-  │In behan.│Feb 28│ Jan  ││
│ │   │          │ verduurz.   │ aanvraag   │         │3 days│      ││
│ │  │ 2024-050 │ Bouwverg.   │ Omgevings- │Ontvangen│Mar 15│:    ││
│ │   │          │ Prinsengr.  │ vergunning │         │18 day│      ││
│ │  │ 2024-051 │ Melding     │ Melding    │Ontvangen│Mar 20│ Maria││
│ │   │          │ wegdek      │            │         │23 day│      ││
│ └───┴──────────┴─────────────┴────────────┴─────────┴──────┴──────┘│
│                                                                     │
│  Showing 6 of 24 open cases · Page 1 of 4    [< 1 2 3 4 >]        │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### 3.3 Detailweergave van een zaak

```
┌─────────────────────────────────────────────────────────────────────┐
│  DOSSIQ > Cases > #2024-042 Bouwvergunning Keizersgracht  [···]   │
├──────────────────────────────────────────────────────────────────────┤
│                                                                     │
│  STATUS TIMELINE                                                    │
│  ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━  │
│  ● Ontvangen    ● In behandeling    ○ Besluitvorming   ○ Afgehandeld│
│    Jan 15          Feb 1              (current)                     │
│                                                                     │
│  ┌──────────────────────────────┐ ┌──────────────────────────────┐ │
│  │ CASE INFO                    │ │ DEADLINE & TIMING            │ │
│  │                              │ │                              │ │
│  │ Title:    Bouwvergunning     │ │ Started:   Jan 15, 2026      │ │
│  │           Keizersgracht 100  │ │ Deadline:  Feb 20, 2026      │ │
│  │ Type:     Omgevingsvergunning│ │                              │ │
│  │ Priority: High               │ │ 🔴 5 DAYS OVERDUE           │ │
│  │ Confid.:  Internal           │ │                              │ │
│  │                              │ │ Processing deadline: 56 days │ │
│  │ ID:       2024-042           │ │ Days elapsed: 41             │ │
│  │ Created:  Jan 15, 2026       │ │ Extension: allowed (+28d)    │ │
│  │                              │ │ [Request Extension]          │ │
│  │ [Change Status ▾]            │ └──────────────────────────────┘ │
│  └──────────────────────────────┘                                  │
│                                                                     │
│  ┌──────────────────────────────┐ ┌──────────────────────────────┐ │
│  │ PARTICIPANTS                 │ │ CUSTOM PROPERTIES            │ │
│  │                              │ │                              │ │
│  │ Handler:                     │ │ Kadastraal nr: AMS04-A-1234  │ │
│  │ 👤 Jan de Vries              │ │ Bouwkosten:    €250,000      │ │
│  │    [Reassign]                │ │ Oppervlakte:   180 m²        │ │
│  │                              │ │ Bouwlagen:     3             │ │
│  │ Initiator:                   │ │                              │ │
│  │ 👤 Petra Jansen (Acme Corp)  │ │ [Edit Properties]            │ │
│  │                              │ └──────────────────────────────┘ │
│  │ Advisor:                     │                                  │
│  │ 👤 Dr. K. Bakker             │                                  │
│  │                              │                                  │
│  │ [+ Add Participant]          │                                  │
│  └──────────────────────────────┘                                  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ REQUIRED DOCUMENTS                              3/5 complete │  │
│  │                                                              │  │
│  │ ✅ Bouwtekening (incoming)           uploaded Jan 16         │  │
│  │ ✅ Constructieberekening (incoming)  uploaded Jan 20         │  │
│  │ ✅ Situatietekening (incoming)       uploaded Jan 22         │  │
│  │ ❌ Welstandsadvies (internal)        required at: Besluit.  │  │
│  │ ❌ Vergunningsbesluit (outgoing)     required at: Afgehand. │  │
│  │                                                              │  │
│  │ [Upload Document]                                            │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌───────────────────┐ ┌────────────────────────────────────────┐  │
│  │ TASKS        3/5  │ │ DECISIONS                              │  │
│  │                   │ │                                        │  │
│  │ ✅ Intake check  │ │ (no decisions yet)                     │  │
│  │ ✅ Site visit    │ │                                        │  │
│  │ 🔄 Review docs  │ │ [+ Add Decision]                       │  │
│  │    Due: Feb 26   │ │                                        │  │
│  │    👤 Jan        │ └────────────────────────────────────────┘  │
│  │ ○ Draft decision │                                              │
│  │ ○ Send result    │                                              │
│  │                   │                                              │
│  │ [+ Add Task]      │                                              │
│  └───────────────────┘                                              │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ ACTIVITY TIMELINE                                [+ Add note]│  │
│  │                                                              │  │
│  │ Feb 25 · Task "Review docs" assigned to Jan de Vries         │  │
│  │                                                              │  │
│  │ Feb 20 · ⚠ DEADLINE PASSED: case is now overdue            │  │
│  │                                                              │  │
│  │ Feb 1  · Status changed to "In behandeling"                  │  │
│  │           by Jan de Vries                                    │  │
│  │                                                              │  │
│  │ Jan 22 · Document uploaded: "Situatietekening"               │  │
│  │           by Petra Jansen (via portal)                       │  │
│  │                                                              │  │
│  │ Jan 20 · Document uploaded: "Constructieberekening"          │  │
│  │                                                              │  │
│  │ Jan 16 · Document uploaded: "Bouwtekening"                   │  │
│  │                                                              │  │
│  │ Jan 15 · Case created from request #REQ-2024-089             │  │
│  │           Type: Omgevingsvergunning                          │  │
│  │           Handler: Jan de Vries                              │  │
│  │           Deadline: Feb 20, 2026 (56 days)                   │  │
│  │                                                              │  │
│  │ [Load more...]                                               │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ SUB-CASES                                                    │  │
│  │                                                              │  │
│  │ (no sub-cases)                                               │  │
│  │ [+ Create Sub-case]                                          │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### 3.4 Taakbord (kanban)

```
┌─────────────────────────────────────────────────────────────────────┐
│  DOSSIQ > Tasks                       [Board | List]  [+ New Task] │
├──────────┬──────────┬──────────┬──────────┬──────────┬──────────────┤
│ Dashboard│  Cases   │  Tasks   │ Decisions│  My Work │   Settings   │
├──────────┴──────────┴──────────┴──────────┴──────────┴──────────────┤
│                                                                     │
│ Case: [All Cases ▾]  Assignee: [All ▾]  Priority: [All ▾]          │
│                                                                     │
│ ┌──────────────┐ ┌──────────────┐ ┌──────────────┐ ┌────────────┐ │
│ │ AVAILABLE    │ │ ACTIVE       │ │ COMPLETED    │ │ TERMINATED │ │
│ │ 4 tasks      │ │ 6 tasks      │ │ 12 tasks     │ │ 1 task     │ │
│ │──────────────│ │──────────────│ │──────────────│ │────────────│ │
│ │┌────────────┐│ │┌────────────┐│ │┌────────────┐│ │┌──────────┐│ │
│ ││Review docs ││ ││Draft reply ││ ││Intake check││ ││Site visit││ │
│ ││Case #042   ││ ││Case #038   ││ ││Case #042   ││ ││Case #039 ││ │
│ ││📅 Feb 26   ││ ││📅 Feb 27   ││ ││✅ Jan 20   ││ ││❌ Feb 15 ││ │
│ ││👤 Jan      ││ ││👤 Maria    ││ ││👤 Jan      ││ ││👤 Pieter ││ │
│ ││⚡ high     ││ ││⚡ urgent   ││ │└────────────┘│ │└──────────┘│ │
│ │└────────────┘│ │└────────────┘│ │┌────────────┐│ │            │ │
│ │┌────────────┐│ │┌────────────┐│ ││Site visit  ││ │            │ │
│ ││Collect info││ ││Assess claim││ ││Case #042   ││ │            │ │
│ ││Case #048   ││ ││Case #045   ││ ││✅ Jan 25   ││ │            │ │
│ ││📅 Mar 1    ││ ││📅 Feb 26   ││ ││👤 Jan      ││ │            │ │
│ ││👤 Jan      ││ ││👤 Pieter   ││ │└────────────┘│ │            │ │
│ │└────────────┘│ │└────────────┘│ │┌────────────┐│ │            │ │
│ │┌────────────┐│ │┌────────────┐│ ││Review      ││ │            │ │
│ ││Contact     ││ ││Prepare     ││ ││budget      ││ │            │ │
│ ││applicant   ││ ││decision    ││ ││Case #038   ││ │            │ │
│ ││Case #050   ││ ││Case #042   ││ ││✅ Feb 10   ││ │            │ │
│ ││📅 Mar 3    ││ ││📅 Mar 5    ││ ││👤 Maria    ││ │            │ │
│ ││👤 Maria    ││ ││👤 Jan      ││ │└────────────┘│ │            │ │
│ │└────────────┘│ │└────────────┘│ │              │ │            │ │
│ │┌────────────┐│ │┌────────────┐│ │ [+3 more]   │ │            │ │
│ ││Check regs  ││ ││Write report││ │              │ │            │ │
│ ││Case #051   ││ ││Case #048   ││ │              │ │            │ │
│ ││📅 Mar 10   ││ ││📅 Mar 1    ││ │              │ │            │ │
│ ││👤:        ││ ││👤 Jan      ││ │              │ │            │ │
│ │└────────────┘│ │└────────────┘│ │              │ │            │ │
│ │              │ │┌────────────┐│ │              │ │            │ │
│ │              │ ││Schedule    ││ │              │ │            │ │
│ │              │ ││hearing     ││ │              │ │            │ │
│ │              │ ││Case #045   ││ │              │ │            │ │
│ │              │ ││📅 Mar 2    ││ │              │ │            │ │
│ │              │ ││👤 Pieter   ││ │              │ │            │ │
│ │              │ │└────────────┘│ │              │ │            │ │
│ │ [+ Add]      │ │ [+ Add]      │ │              │ │            │ │
│ └──────────────┘ └──────────────┘ └──────────────┘ └────────────┘ │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

**Opbouw van een taakkaart:**
```
┌──────────────────┐
│ Task Title       │  ← Title (clickable → task detail or case)
│ Case #042        │  ← Parent case reference (clickable)
│ 📅 Feb 26        │  ← Due date (red if overdue)
│ 👤 Jan           │  ← Assignee avatar + name
│ ⚡ high          │  ← Priority badge (if not normal)
│ 🔴 1 day overdue │  ← Overdue warning (if applicable)
└──────────────────┘
```

### 3.5 Weergave Mijn werk

```
┌─────────────────────────────────────────────────────────────────────┐
│  DOSSIQ > My Work                               [Filter ▾] [Sort] │
├──────────┬──────────┬──────────┬──────────┬──────────┬──────────────┤
│ Dashboard│  Cases   │  Tasks   │ Decisions│  My Work │   Settings   │
├──────────┴──────────┴──────────┴──────────┴──────────┴──────────────┤
│                                                                     │
│  Showing: [All ▾]  Cases (3) · Tasks (4)              7 items total │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ 🔴 OVERDUE                                                   │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [CASE] #2024-042 Bouwvergunning      ⚡ HIGH          │  │  │
│  │ │ Type: Omgevingsvergunning · Status: In behandeling     │  │  │
│  │ │ Deadline: Feb 20, 2026               🔴 5 days overdue │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [CASE] #2024-038 Subsidie innovatie                    │  │  │
│  │ │ Type: Subsidieaanvraag · Status: Besluitvorming        │  │  │
│  │ │ Deadline: Feb 23, 2026               🔴 2 days overdue │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ DUE THIS WEEK                                                │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [TASK] Review documents                  ⚡ HIGH       │  │  │
│  │ │ Case: #2024-042 Bouwvergunning Keizersgracht           │  │  │
│  │ │ Due: Feb 26, 2026  (1 day)                             │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [CASE] #2024-048 Subsidie verduurzaming   normal       │  │  │
│  │ │ Type: Subsidieaanvraag · Status: In behandeling        │  │  │
│  │ │ Deadline: Feb 28, 2026  (3 days)                       │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [TASK] Collect information                normal       │  │  │
│  │ │ Case: #2024-048 Subsidie verduurzaming                 │  │  │
│  │ │ Due: Mar 1, 2026  (4 days)                             │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ UPCOMING                                                     │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [TASK] Contact applicant                 normal        │  │  │
│  │ │ Case: #2024-050 Bouwvergunning Prinsengracht           │  │  │
│  │ │ Due: Mar 3, 2026                                       │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ [TASK] Prepare decision                  normal        │  │  │
│  │ │ Case: #2024-042 Bouwvergunning Keizersgracht           │  │  │
│  │ │ Due: Mar 5, 2026                                       │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### 3.6 Beheerinstellingen: beheer van zaaktypen

```
┌─────────────────────────────────────────────────────────────────────┐
│  Administration > Dossiq                                           │
├──────────────────────────────────────────────────────────────────────┤
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ CASE TYPES                                 [+ Add Case Type] │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │ ★ Omgevingsvergunning (default)           Published   │  │  │
│  │ │   Deadline: 56 days · 4 statuses · 3 result types     │  │  │
│  │ │   Valid: Jan 2026 – Dec 2027                           │  │  │
│  │ │                                              [Edit ▸]  │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │   Subsidieaanvraag                        Published   │  │  │
│  │ │   Deadline: 42 days · 3 statuses · 2 result types     │  │  │
│  │ │   Valid: Jan 2026 – (no end)                           │  │  │
│  │ │                                              [Edit ▸]  │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │   Klacht behandeling                      Published   │  │  │
│  │ │   Deadline: 28 days · 3 statuses · 2 result types     │  │  │
│  │ │   Valid: Jan 2026 – (no end)                           │  │  │
│  │ │                                              [Edit ▸]  │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  │                                                              │  │
│  │ ┌────────────────────────────────────────────────────────┐  │  │
│  │ │   Bezwaarschrift                    ⚠ DRAFT           │  │  │
│  │ │   Deadline: 84 days · 2 statuses (incomplete)          │  │  │
│  │ │   Valid: (not set)                                     │  │  │
│  │ │                                              [Edit ▸]  │  │  │
│  │ └────────────────────────────────────────────────────────┘  │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```

### 3.7 Beheerinstellingen: details van een zaaktype (bewerkmodus)

```
┌─────────────────────────────────────────────────────────────────────┐
│  Administration > Dossiq > Omgevingsvergunning            [Save]   │
├──────────────────────────────────────────────────────────────────────┤
│                                                                     │
│  ┌─────────┬──────────┬──────────┬──────────┬──────────┬────────┐  │
│  │ General │ Statuses │ Results  │  Roles   │Properties│  Docs  │  │
│  ├─────────┴──────────┴──────────┴──────────┴──────────┴────────┤  │
│  │                                                              │  │
│  │ GENERAL                                                      │  │
│  │                                                              │  │
│  │ Title:              [Omgevingsvergunning              ]      │  │
│  │ Description:        [Vergunning voor bouwactiviteiten ]      │  │
│  │ Purpose:            [Beoordelen bouwplannen           ]      │  │
│  │ Trigger:            [Aanvraag van burger/bedrijf      ]      │  │
│  │ Subject:            [Bouw- en verbouwactiviteiten     ]      │  │
│  │                                                              │  │
│  │ Processing deadline: [56] days (ISO: P56D)                   │  │
│  │ Service target:      [42] days (ISO: P42D)                   │  │
│  │ Extension allowed:   [✓] Period: [28] days (ISO: P28D)       │  │
│  │ Suspension allowed:  [✓]                                     │  │
│  │                                                              │  │
│  │ Origin:             (●) External  ( ) Internal               │  │
│  │ Confidentiality:    [Internal           ▾]                   │  │
│  │ Publication req.:   [✓] Text: [Bouwvergunning verleend...]   │  │
│  │                                                              │  │
│  │ Valid from:         [2026-01-01]                              │  │
│  │ Valid until:        [2027-12-31]                              │  │
│  │ Status:             (●) Published  ( ) Draft                 │  │
│  │                                                              │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ STATUSES (drag to reorder)                       [+ Add]    │  │
│  │                                                              │  │
│  │ ☰ 1. Ontvangen                              [ ] Final      │  │
│  │ ☰ 2. In behandeling            notify: [✓]  [ ] Final      │  │
│  │       Text: "Uw zaak is in behandeling genomen"              │  │
│  │ ☰ 3. Besluitvorming                         [ ] Final      │  │
│  │ ☰ 4. Afgehandeld               notify: [✓]  [✓] Final      │  │
│  │       Text: "Uw zaak is afgehandeld"                         │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ RESULT TYPES                                     [+ Add]    │  │
│  │                                                              │  │
│  │ • Vergunning verleend    Archive: retain   Retention: 20yr  │  │
│  │ • Vergunning geweigerd   Archive: destroy  Retention: 10yr  │  │
│  │ • Ingetrokken            Archive: destroy  Retention: 5yr   │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ ROLE TYPES                                       [+ Add]    │  │
│  │                                                              │  │
│  │ • Aanvrager            Generic: initiator                    │  │
│  │ • Behandelaar          Generic: handler                      │  │
│  │ • Technisch adviseur   Generic: advisor                      │  │
│  │ • Beslisser            Generic: decision_maker               │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ PROPERTY DEFINITIONS                             [+ Add]    │  │
│  │                                                              │  │
│  │ • Kadastraal nummer     text    max: 20    req @ In behand. │  │
│  │ • Bouwkosten            number              req @ Besluit.  │  │
│  │ • Oppervlakte           number              optional        │  │
│  │ • Bouwlagen             number              optional        │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
│  ┌──────────────────────────────────────────────────────────────┐  │
│  │ DOCUMENT TYPES                                   [+ Add]    │  │
│  │                                                              │  │
│  │ • Bouwtekening          incoming   req @ In behandeling      │  │
│  │ • Constructieberekning  incoming   req @ In behandeling      │  │
│  │ • Situatietekening      incoming   req @ In behandeling      │  │
│  │ • Welstandsadvies       internal   req @ Besluitvorming      │  │
│  │ • Vergunningsbesluit    outgoing   req @ Afgehandeld         │  │
│  └──────────────────────────────────────────────────────────────┘  │
│                                                                     │
└─────────────────────────────────────────────────────────────────────┘
```
