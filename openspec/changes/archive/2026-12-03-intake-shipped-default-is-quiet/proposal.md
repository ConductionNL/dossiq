# Proposal: intake-shipped-default-is-quiet

## Summary

`portal_filing_case_types` defaults to dossiq's shipped paths (bezwaar, klacht,
Woo). An instance that sets nothing and installs only other case types (a
register of companies) logged a warning "no case type answers to the configured
reference" on every portal contributions read, which reads as a broken intake.
A shipped reference that answers to nothing now logs at debug; a reference the
instance configured itself still warns.
