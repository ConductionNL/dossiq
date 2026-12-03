---
kind: code
---

# Proposal: menu-overlay-app-config

## Why

The navigation comes from one manifest and a structure profile (`src/menu-layout.simple.json` or `src/menu-layout.json`). Both are the same on every instance. An instance that tells a different story cannot change a caption, lift a definitions page into the main list or drop an entry without a code change.

The KvK boards (Sidebar, app dossiq) draw the case caption as "Handelsregister" with Zaaktypen under it, and the relations as Ondernemingen and Personen. Case types sit in the settings foldout today, the caption reads Zaken, and Objecten is in the list. A registration office is one configuration, not a reason to fork the profile.

## What changes

1. A new app config key `menu_overlay`: one JSON object shaped like a profile file (`menu`, `removals`, `settingsSection`, `integrationsSection`, `relocations`, `nav`, `pages`). `MenuOverlay::decode()` reads it; anything that is not a JSON object reads as no overlay, unknown keys are dropped.
2. The page controller hands it to the frontend as initial state, next to `menu_structure`.
3. `withProfileOverlay()` in `src/utils/structureProfile.js` applies it over the profile the instance picked: overlay menu entries go first (first definition of a key wins), id lists are unioned, `relocations` and `nav` merge per key, page overlays apply after the profile's. An id the overlay lists in `menu` comes off the profile's `removals` and `settingsSection`.
4. Dossiq's `kvk` example set writes the overlay for the KvK story through its `appConfig`.

Nothing in code names KvK. Every instance without the key keeps its navigation byte for byte.

## Rollback

Revert the commit; an instance that stored the key keeps it, unread.
