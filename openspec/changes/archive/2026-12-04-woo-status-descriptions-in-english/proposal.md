# Woo status descriptions in English

## Why

After the case words and labels read in the portal's language, MijnOverheid (voorbeeld) in English still showed the Woo request's step descriptions and "About the status" in Dutch: the woo-verzoek v2 statusTypes carried `publicDescription` as a Dutch string, and `portalTranslations` held no description.

## What changes

- The five woo-verzoek v2 statusTypes carry `publicDescription` as `{nl, en}` (the schema declares it translatable).
- `CaseTypeReader::statusPublicDescriptions()` (public description only, never `description`); `ApplicantTermNoteListener` writes `statusPublicDescription` into `portalTranslations`.
