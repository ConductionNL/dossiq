## ADDED Requirements

### Requirement: An instance can overlay the structure profile through app config (REQ-PNDG-010)

The app config key `menu_overlay` SHALL hold a JSON object shaped like a structure profile file, and the frontend SHALL apply it over the profile the instance picked before it builds a route. A value that is not a JSON object SHALL read as no overlay.

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset, empty or not a JSON object
- WHEN a user opens dossiq
- THEN the navigation is exactly the profile's

#### Scenario: an overlay renames a caption and lifts an entry into the main list
- GIVEN `menu_overlay` holds `{"menu":[{"id":"CasesCaption","label":"Handelsregister"},{"id":"CaseTypesMenu","section":"main","order":29}]}`
- WHEN a user opens dossiq on the simple profile
- THEN the cases caption reads "Handelsregister"
- AND "Case types" is listed under it in the main navigation, not in the settings foldout
- AND its route, icon and every entry the overlay does not name are unchanged

#### Scenario: an overlay removes an entry and narrows a page
- GIVEN `menu_overlay` holds `{"removals":["CaseObjectsMenu"],"pages":[{"id":"CaseTypes","title":"Zaaktypen Handelsregister"}]}`
- WHEN a user opens dossiq
- THEN Objects is not in the navigation and its page stays routable
- AND the case types page is titled "Zaaktypen Handelsregister", after the profile's own overlay on that page

#### Scenario: an example set configures it
- GIVEN the `kvk` example set is installed
- THEN the main navigation reads Dashboard, Mijn werk, Werkvoorraad; Handelsregister with Alle zaken, Werkbord, Taken, Zaaktypen; Relaties with Ondernemingen, Personen
