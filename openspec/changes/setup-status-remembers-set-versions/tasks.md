# Tasks: setup-status-remembers-set-versions

- [x] 1. `InstalledSetVersions` keeps a complete read in the distributed cache per reader under a generation token; `forget()` replaces the token; `ShippedConfigurationService` takes it injected and forgets again after the ledger write.
- [x] 2. `ShippedPackageRecordTest`: a second request answers from the kept read without a ledger search; a write in one request is seen by the next; another reader reads the ledger itself; a read that ran during a write is not kept.
