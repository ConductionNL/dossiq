---
kind: code
depends_on: []
---

# Proposal: pdok-through-integriq

## Summary

The address search reaches the PDOK Locatieserver through an integriq source, so
`PdokLocatieserverService` holds no HTTP client.

## Why

Story ConductionNL/dossiq#11321, split from ConductionNL/dossiq#10456. The BRK
adapter already goes through integriq (#11286); the address search kept a direct
HTTP path and a fallback to it.

## What changes

- Every Locatieserver read is a call to the integriq source `pdok-locatieserver`
  (or the source named by `pdok_locatieserver_source`), seeded by ConductionNL/integriq.
- The direct HTTP path, the direct fallback and `IClientService` are gone. The
  `pdok_locatieserver_endpoint` key is no longer read: the source owns the location.
- Without integriq a read fails as an upstream outage (status 503): no documents,
  counted towards the outage budget, and the caller falls back to free text.
- A gateway error that carries an HTTP status keeps it, so a 4xx does not count
  towards the outage budget and a 5xx does.
