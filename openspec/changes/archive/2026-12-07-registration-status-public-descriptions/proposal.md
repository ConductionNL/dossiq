# The first-registration statuses tell the applicant what they mean

## Why
The case page in a portal opens with the status badge and a lead, and its steps card lists what happened. Both
read what a status means to the applicant from the status type's `publicDescription`
(`statusPublicDescription` on the case, `CaseSteps` per step). The `handelsregister-inschrijving` package
declares none, so the KvK case page (board kvk/PtStatus) shows a one-line lead and bare step titles where the
board draws a two-line lead and a line under each step.

## What changes
- Every status type of the five case types in `handelsregister-inschrijving` gets a `publicDescription`
  (nl and en): written for the applicant, in the je-form the KvK portal uses. The internal `description`,
  written for a handler, stays as it is and is still never published.
- Package version 1.2.0 to 1.3.0.

No code changes. Packages other than `handelsregister-inschrijving` are untouched, so every other case type and
portal (Zuiddrecht among them) reads exactly as before.

## How a portal uses it
A portal's `recordHeads` intro can name `{statusPublicDescription}`; mijn-kvk does so in portaliq. The steps card
shows the description under each step without configuration.
