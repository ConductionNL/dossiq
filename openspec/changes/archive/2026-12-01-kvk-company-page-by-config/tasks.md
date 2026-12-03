# Tasks: kvk-company-page-by-config

- [x] 1. `kvk` example set: overlay renames the Organisations list Ondernemingen and drops the place filter.
- [x] 2. `kvk` example set: overlay sets the OrganisationDetail breadcrumb, status pill, KVK-nummer chip and meta line.
- [x] 3. vitest (`tests/vitest/menuOverlay.spec.js`) asserts the overlay on the built pages and the seeded fields.
- [x] 4. Live check on a KvK instance after `example-set:install kvk`: done 1 Dec 2026 on NC 34.0.6 + PostgreSQL 16, OpenRegister main c33b0ee6, dossiq development 91078421; install exit 0, every declared object kept; as sanne.verhoeven the list is titled Ondernemingen with companies from every place, and Groenwerk Van Dijk B.V. shows breadcrumb Ondernemingen, pill Actief, KVK 90733105, "ingeschreven" with its date and the Key facts, Establishments, Officers and Beneficial owners cards.
