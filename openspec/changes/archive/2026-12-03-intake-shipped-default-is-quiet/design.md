# Design

`IntakeCaseTypes::usesShippedDefault()` is true when the setting is empty or
equal to `SHIPPED`. `caseTypeFor()` logs the miss at debug in that case and at
warning otherwise. No behaviour other than the log level changes.
