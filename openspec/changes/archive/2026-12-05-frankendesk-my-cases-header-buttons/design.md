# Design
`CnIndexPage.resolvedHeaderButtons` reads `headerButtons` through the saved view's overrides
(`SAVED_VIEW_CONFIG_KEYS` of the locked nextcloud-vue 2.312.0-dev.7). A labelled export keeps its label and takes
the named icon; the add button takes the plus. With header buttons shown, `actionsMenuShown` is false (the page sets
no `showActionsMenu`), so the Acties menu goes. "Export" and its Dutch "Exporteren" are in Dossiq's catalogue.

Board DqCases also draws Kolommen (a column picker) beside the title. nextcloud-vue has no header button that opens
the column picker, so it is left out here; it would be a generic `columns` header button action in nextcloud-vue.
