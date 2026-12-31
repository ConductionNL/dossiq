# Proposal: a besluit create requires its besluittype

## Why

`checkBesluittype()` returned nothing for an empty value, so a besluit could be created without the type that decides its rules. The spec scenario also named `beslissingstype`, a field BRC 1.1.0 does not have.

## What changes

- `rulesBesluitenCreate()` refuses a body with a missing or empty `besluittype`: HTTP 400, one `invalidParams` entry with `code: required` and `name: besluittype`. The check runs before the other checks.
- The scenario in `zgw-business-rules-compliance` names `besluittype`.
