# The ai-oversight-log spec describes the Settings entry that dossiq keeps

## Why
The scenario "Oversight page lists AI activity" said dossiq has an AI oversight index page with a detail page. That page moved to hermiq. dossiq keeps only the Settings entry `AiOversightLink` to `/apps/hermiq/ai-oversight`, shown while hermiq is installed.

## What changes
- The requirement "Oversight surface" and its scenario describe the Settings entry, not a list and detail page in dossiq.
- A new scenario "No hermiq, no entry" states the visibility rule the vitest test pins.
- No code changes.
