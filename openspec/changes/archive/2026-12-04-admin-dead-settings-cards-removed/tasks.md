# Tasks: admin-dead-settings-cards-removed

- [x] 1. Mandate settings card removed (keys kept)
- [x] 2. Consultation placeholder line removed
- [x] 3. Tests
- [x] 4. Feature (coordinator): readers for the consultation and mandate settings
  - Consultation half built: archive/2026-10-30-consultation-settings-readers (default term, warning offset,
    external response address, bottleneck threshold each have a reader).
  - [moved: procedures-are-configuration-dossiq T12] Mandate half (4 Dec 2026, helper-dossiq-2): the three
    keys `mandaat_decidesk_connection`, `mandaat_default_extension_days`, `mandaat_auto_finalize_approved`
    still have no reader (only AdminTabState and the ConfigKeys allowlist name them). They are knobs of the
    mandate registry, which T12 (R9) moves into decidiq, so their readers are built there or the keys go with
    it; a dossiq reader now would be written against a registry that is leaving. Noted under T12.
