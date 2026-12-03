## ADDED Requirements

### Requirement: An instance overlay can add a team work queue view to the cases list (REQ-PNDG-011)

An instance overlay (`menu_overlay`) SHALL be able to append a seeded saved view to the Cases page through `configAppend.defaultSavedViews`, with its own title, columns and quick filters, and point a menu entry at it through the entry's `query.savedView`. The shipped views and the shipped Queue entry SHALL stay unchanged on an instance without the overlay.

#### Scenario: the KvK werkvoorraad
- GIVEN the `kvk` example set is installed
- WHEN a member of the registration team opens Werkvoorraad in the navigation
- THEN the cases list opens on the view `werkvoorraad`, titled "Werkvoorraad Handelsregister"
- AND it lists every case of the reader's team, claimed or not
- AND its columns are Zaak, Onderneming, KVK-nummer, Stap, Status, Termijn and Behandelaar
- AND Onderneming and KVK-nummer show the case's own answers `handelsnaam` and `kvkNummer`
- AND its tabs are Open, Termijn deze week, Wacht op ondernemer and Afgesloten, each with its count

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset
- WHEN a user opens Queue
- THEN it opens the unclaimed pool of the user's team, as before
