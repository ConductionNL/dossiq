# Widget Zaak starten

## Samenvatting

Dashboardwidget om nieuwe zaken te starten vanaf het Nextcloud-dashboard of LaunchPad, zonder eerst de Dossiq-app te openen.

## Overzicht

Zaakbehandelaars starten de hele dag door nieuwe zaken. De widget Zaak starten haalt de drempel weg: je maakt een zaak met één klik, direct vanaf het startscherm van Nextcloud. De widget toont de beschikbare zaaktypen als klikbare kaarten. Klik je op een zaaktype, dan wordt een nieuwe zaak aangemaakt en ga je naar de detailpagina van die zaak.

Bij zaakgericht werken bij de overheid is een snelle intake belangrijk. Inwoners bellen of komen langs, en de zaakbehandelaar moet direct een nieuwe zaak registreren. Deze widget brengt het aantal klikken terug van 3 à 4 naar 1 à 2.

## Belangrijkste mogelijkheden

- **Snelstartkaarten per zaaktype**: toont de ingerichte zaaktypen als klikbare kaarten met titels
- **Zaak direct aanmaken**: maakt een zaak aan via de OpenRegister-API en opent de detailpagina van de nieuwe zaak
- **Lege toestand**: zijn er geen zaaktypen ingericht, dan verwijst een melding beheerders naar de instellingen van Dossiq
- **Laadtoestand**: toont een laadindicator tijdens het ophalen van de zaaktypen
- **Meertaligheid**: alle tekst in de widget is beschikbaar in het Nederlands en het Engels
- **Werkt met LaunchPad**: de widget verschijnt vanzelf zodra LaunchPad de geregistreerde Nextcloud-widgets vindt

## Technische details

| Onderdeel | Bestand |
|-----------|------|
| PHP-widgetklasse | `lib/Dashboard/StartCaseWidget.php` |
| Vue-component | `src/views/widgets/StartCaseWidget.vue` |
| Webpack-entry | `src/startCaseWidget.js` |
| Registratie | `lib/AppInfo/Application.php` |

## Gerelateerd

- Oorspronkelijk issue: [#105](https://github.com/ConductionNL/dossiq/issues/105)
- Volgissue: [#107](https://github.com/ConductionNL/dossiq/issues/107)
- OpenSpec-change: `openspec/changes/archive/2026-03-24-start-case-widget/`
