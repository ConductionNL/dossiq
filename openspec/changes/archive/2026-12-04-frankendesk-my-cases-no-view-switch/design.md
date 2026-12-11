# Design
`CnIndexPage.viewSwitchDisabledModes` takes the modes `viewSwitch` lists (default table, cards, board, map) that
the page does not offer and hands them to `CnActionsBar` as disabled segments. With `viewSwitch: ["table"]` that
list is empty and the switch has one segment, which `CnActionsBar` does not draw (`viewSegments.length > 1`).
`viewSwitch` is in `SAVED_VIEW_CONFIG_KEYS` of the locked nextcloud-vue (2.312.0-dev.6), so it holds only while the
view is active.
