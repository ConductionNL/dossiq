# The retention report is a report template on OpenRegister's engine

The retention report (closed cases nominated for destruction or for transfer in a year, the
overdue ones still waiting to be archived, and a count per action year) is computed by app
code: `RetentionReportController`, `RetentionReport` and `RetentionFigures`. OpenRegister's
report engine now counts with conditions against `TODAY`, groups, and lists objects as rows, so
the figures become report templates the app ships as seed objects, and the app's own report code
goes.

One template has one data source and one period. The year's figures run on the action date over
the chosen year (`retention`); the overdue count ignores the year (`retention-overdue`); the
per-year counts ignore it too (`retention-by-year`). The route keeps its response shape, so the
screen and its Playwright spec do not change.

Story: ConductionNL/dossiq#10431. Built in slices: the templates and their parity fixture first,
then the route and screen, then removal of the old classes.
