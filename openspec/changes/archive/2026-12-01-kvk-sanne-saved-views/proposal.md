# The KvK set gives Sanne her two saved views in the menu

## Why

Board kvk/Sidebar draws Dossiq's navigation for Sanne Verhoeven with a "Mijn weergaven" block holding two of her own
saved views: Inschrijvingen vandaag and Termijn deze week. The kvk example set declares no views, so the block is
missing on the KvK demo and compdiff flags the sidebar.

## What changes

- Dossiq's part of the `kvk` example set declares two private saved views owned by Sanne Verhoeven, with the same
  `views` rows the Zuiddrecht set already uses for Pieter.
- A user preference `pref_cn_saved_view_menu` puts both in her menu, quoting each by `{{view:key.uuid}}`.

Configuration only: no code changes, nothing KvK-specific outside the example set.
