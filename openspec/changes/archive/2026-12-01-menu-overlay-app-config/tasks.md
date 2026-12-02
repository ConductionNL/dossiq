# Tasks: menu-overlay-app-config

- [x] 1. `MenuOverlay` service: key, decode, unit test.
- [x] 2. `DashboardController` provides `menu_overlay` as initial state; key on `ConfigKeys::ALL`.
- [x] 3. `withProfileOverlay()` in `structureProfile.js`, applied in `main.js`; vitest.
- [x] 4. `kvk` example set: `appConfig` `menu_overlay` drawing the Sidebar board's dossiq navigation; vitest asserts the order.
- [x] 5. Live check on a KvK instance after `example-set:install kvk`: checked live 1 Dec 2026 (NC 34, PostgreSQL 16, OpenRegister main, kvk set) as sanne.verhoeven: the navigation reads Dashboard, Mijn werk, Werkvoorraad; Handelsregister with Alle zaken, Werkbord, Taken, Zaaktypen; Relaties with Ondernemingen, Personen; Objecten is gone.
