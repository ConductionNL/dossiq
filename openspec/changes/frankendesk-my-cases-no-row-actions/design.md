# Design
A saved view's overrides lay page config over the case list while the view is active (nextcloud-vue
`SAVED_VIEW_CONFIG_KEYS`). With `actions: []` the page's declared row actions (claim and the rest) fall away for this
view; with the three built-in toggles off nothing is left, so CnIndexPage draws no row actions column. `headerFilters:
false` drops the filter buttons on the column heads. Sorting by a click on a column head stays.
