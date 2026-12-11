# Signaleringswidgets

**Issue:** #88
**Branch:** `feature/88/signalering-widgets`

## Overzicht

De signaleringsfunctie voegt zes widgets toe aan het Nextcloud Dashboard. Daarmee zien behandelaars direct welke zaken aandacht nodig hebben.

## Widgets

| Widget | ID | Doel |
|--------|-----|---------|
| Zaakoverzicht | `procest_cases_overview_widget` | Lijst van recente open zaken |
| Deadlinemeldingen | `procest_deadline_alerts_widget` | Zaken die hun doorlooptijd naderen |
| Zaken over termijn | `procest_overdue_cases_widget` | Zaken die hun termijn hebben overschreden |
| Vastgelopen zaken | `procest_stalled_cases_widget` | Zaken zonder recente activiteit |
| Taakherinneringen | `procest_task_reminders_widget` | Naderende deadlines van taken |
| Mijn taken | `procest_my_tasks_widget` | Taken die aan de ingelogde gebruiker zijn toegewezen |

## Architectuur

Alle widgets zijn PHP-klassen in `lib/Dashboard/` die `OCP\Dashboard\IWidget` implementeren. Ze laden Vue-componenten via `Util::addScript()` en delen één stylesheet (`dashboardWidgets`).

De Vue-componenten halen hun gegevens tijdens het draaien op uit de OpenRegister-backend, via de Pinia-store van Dossiq. De PHP-laag slaat geen gegevens op. De widgets zijn alleen metadata-wrappers die het frontendcomponent opstarten.

## Testen

De unittests staan in `tests/Unit/Dashboard/SignaleringWidgetsTest.php`. Ze controleren dat:
- Elke widget zijn eigen, unieke ID teruggeeft
- Alle widget-ID's binnen de set uniek zijn
- Alle widgets een niet-lege titel teruggeven (vertaald via IL10N)
- Alle widgets een URL terug naar de dashboardroute van Dossiq geven
- De volgorde van de widgets consistent is (Deadline > Cases)
