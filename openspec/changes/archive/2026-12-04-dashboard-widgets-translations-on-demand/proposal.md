# Proposal: dashboard-widgets-translations-on-demand

## Why

`Util::addScript()` adds the app's translation catalogue with every script it
adds, unless the file name holds "l10n". The dashboardWidgets registrar is
added on every Nextcloud Dashboard, drawn or not, so every Dashboard of every
reader whose language is not English loaded dossiq's whole catalogue for it:
`l10n/nl.js` is 1,421,394 bytes, 13,733 strings, of which the registrar uses
none. Measured on the sandbox reference stack (Dutch reader, no dossiq widget
on the layout, with pipelinq's catalogue the same way): the core Dashboard took
674 ms pooled, 637 ms with both catalogues left out.

## What

The registrar is written and added as `dossiq-dashboardWidgets-l10nOnDemand.js`,
so core adds no catalogue with it. When the Dashboard draws the first dossiq
widget, the registrar loads the catalogue in the page's language
(`apps/dossiq/l10n/<lang>.js`, next to its own script, with its cache key and
CSP nonce) together with the widgets module, and mounts the widget when both
are in. A catalogue the page already holds is not asked again; one that does
not load leaves the widgets in English.
