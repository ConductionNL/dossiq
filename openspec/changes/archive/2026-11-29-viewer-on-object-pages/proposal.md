# Proposal: viewer-on-object-pages

## Summary

The Nextcloud Viewer's scripts load with the files surfaces when an object's page opens, not on every dossiq page.

## Why

Every dossiq page dispatched the Viewer's `LoadViewer` event, so core put the viewer, text viewer, PDF viewer and files reference scripts on lists and dashboards that open no files. They ran before dossiq's own bundle, on the path to first content. Sandbox reference stack (nginx, php-fpm 8.3 + opcache, MariaDB, APCu, Redis; NC 34.0.6; demo seed; admin), 6 interleaved rounds x 7 warm: Cases 1577/1766/1853/1694/1844 -> 1433/1686/1575/1400/1667/1609 ms (first content 900-1112 -> 748-960), My work 1522/1520/1712/1545/1670/1577 -> 1296/1557/1351/1249/1297/1345 ms.

## What changes

- `SurfaceLoadEvents::PAGE_SURFACE_EVENTS` is empty; `LoadViewer` joins `FILES_SURFACE_EVENTS`, dispatched by the bare `files-surfaces` page the bundle already fetches (idle, after navigation) once it opens an object's page.
- The Viewer registers late handlers on each open, so loading after DOMContentLoaded is supported. Until it has loaded, a file opens through the library's `useFileOpener` fallback (preview, new tab or the Files app).
