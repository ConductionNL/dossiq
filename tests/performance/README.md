# Performance checks

## Cases through the objects API

`objects-api.py` measures list, search, read and create of Dossiq's cases through OpenRegister's objects API, at 1 and 10 users, warm, median of five rounds. With `--check` it exits 1 when an operation is over its budget or a call failed. The budget is OpenRegister's (ConductionNL/openregister#17840): list, search and read at most 300 ms, create at most 500 ms.

Measure on a stack like the one the budget is set for, or the figures say more about the stack than about the app:

- Nextcloud on PostgreSQL, with APCu as `memcache.local`. SQLite fails a 10-user create with "database is locked".
- PHP-FPM (20 workers) behind nginx. The `php -S` server of the sandbox, with Xdebug loaded, adds 120 to 175 ms to every request.
- An app password (`occ user:auth-tokens:add admin`), written to the file `--password-file` names. A login password adds about 200 ms to every request, because Nextcloud checks its hash each time.

```bash
python3 tests/performance/objects-api.py --base http://127.0.0.1:8090 --password-file <token file> --check
```

To see what Dossiq itself adds, run it again after `occ app:disable dossiq`. The register and its objects stay, but list and search then fail, so only read and create compare.

### Figures, 27 Dec 2026

Nextcloud 35.0.4 on PostgreSQL 16, APCu, PHP-FPM 8.4 (20 workers) behind nginx, Xdebug off, app password. OpenRegister at `main`, Dossiq at `feature/performance`. Median in ms:

| Operation | Dossiq on, 1 user | Dossiq on, 10 users | Dossiq off, 1 user | Dossiq off, 10 users | Budget |
|---|---|---|---|---|---|
| list | 62 | 144 | fails | fails | 300 |
| search | 74 | 177 | fails | fails | 300 |
| read | 58 | 150 | 60 | 141 | 300 |
| create | 141 | 394 | 96 | 261 | 500 |

Every operation is inside its budget at both loads, with no failed calls. Dossiq adds nothing measurable to a read, and about 45 ms to a create at 1 user (130 ms at 10 users): its listeners run on the case and on the handler period the create adds.

`budget.json` is a different budget: the per-request limits the Newman package read-back checks in CI.
