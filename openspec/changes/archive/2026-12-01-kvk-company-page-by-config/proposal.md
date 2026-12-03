# Proposal: kvk-company-page-by-config

## Why
Board kvk/DqCompany draws the company page of a register office: breadcrumb and navigation say Ondernemingen, the
header carries the legal status pill (Actief), the KVK number and the line "ingeschreven <datum>", and the list is
not narrowed to one municipality. The page itself (Kerngegevens, Vestigingen, Functionarissen, UBO's, Verbonden met)
already comes from nextcloud-vue's `cn:organisation-detail` with the cast's register data, and the company's cases
from the requester relation (#7682). What is left is naming and the header, and that is configuration of the story.

## What changes
- No code. The `kvk` example set's `menu_overlay` app config gains two page overlays:
  - `Organisations`: title Ondernemingen, the municipality place filter taken out (`defaultFilters: null`), a Dutch
    search placeholder.
  - `OrganisationDetail`: breadcrumb Ondernemingen, a `legalStatus` status pill without a value allowlist, the
    `kvkNumber` header chip, header meta `ingeschreven {registeredOn|longdate:year}` (the open-case count line is
    taken out for this story).
- A vitest case pins the overlay and the seeded fields it reads.

## Not in this change (follow-ups)
- Labelled header fields (KVK-nummer / Hoofdvestiging / Bezoekadres) as the board draws them: header chips show a
  value only and read a top-level key; that is a nextcloud-vue option.
- Header actions Uittreksel and Wijziging doorgeven: an open-form cannot preset a case type by package lookup.
- "voortzetting van ..." on the meta line (reads a related organisation).
