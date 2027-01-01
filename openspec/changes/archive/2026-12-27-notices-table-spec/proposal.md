# The notices-table spec describes the endpoint source the widget has

## Why
The spec said the Termijnbewaking notices-of-default table carries `register`, `schema`, `filter` and `limit` on its content. The widget reads the endpoint source `/apps/dossiq/api/deadlines/notices` and carries no register, schema or source; `tests/vitest/termijnNoticesTable.spec.js` pins that.

## What changes
- The requirement is renamed "The notices table reads its rows from the notices endpoint" and describes the endpoint source and the limit of 10.
- The DqDeadlines scenario links the vitest test that pins the widget.
- No code changes; the test's `@spec` anchor and header comment follow the new heading.
