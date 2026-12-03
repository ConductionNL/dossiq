# Proposal: dashboard-widgets-on-demand

## Why

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page, whether the user shows the widget or not. dossiq's `DashboardPageWidget::load()`
added the shared vendor chunk (473 KB), the shared nextcloud-vue chunk
(3.7 MB), the library stylesheet (1.09 MB) and the widget entry (405 KB), so
every Dashboard load of every user paid for them: measured on the sandbox
reference stack, the core Dashboard (no dossiq widget on the layout) took
466/522/488 ms with dossiq enabled against 442/470/457 ms with it disabled.

## What

`load()` adds only the dashboardWidgets entry, which registers each widget id
with `OCA.Dashboard` and imports nothing from the library. The widgets
(`dashboardWidgetsApp.js`, the library's `registerNcDashboardWidgets` as
before) load as an async chunk on the first dossiq widget the Dashboard draws,
and link the library stylesheet then.
