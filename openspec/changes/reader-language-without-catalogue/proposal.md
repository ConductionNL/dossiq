# Proposal: reader-language-without-catalogue

## Summary

A translatable register value (case type title, status name) is read in the reader's language without loading dossiq's whole translation catalogue.

## Why

`TranslatedText::forReader()` asked the injected `IL10N` for its language code. Nextcloud's lazy translator decodes the app's entire catalogue (dossiq's nl.json is 1.36 MB) to answer that, so `GET /api/manifest` spent ~8 ms of its ~36 ms controller time decoding translations it never used. Sandbox reference stack, excimer, 12 requests: manifest CPU 75.8 -> 69.7 ms per request, `LazyL10N::getL` gone from the profile.

## What changes

- `TranslatedText` takes an optional `IFactory` and names the language through `findLanguage('dossiq')`, which reads no catalogue; dependency injection supplies it. Without one, the translator and then Dutch-first decide, as before.
