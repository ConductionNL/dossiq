## ADDED Requirements

### Requirement: An instance overlay can name and head the organisation pages of a story (REQ-PNDG-012)

An instance overlay (`menu_overlay`) SHALL be able to retitle the Organisations list, remove its default filters,
and replace the OrganisationDetail header keys (`breadcrumb`, `statusPill`, `headerFields`, `headerMeta`) after the
page template is expanded, keeping the template's cards. Without the overlay both pages SHALL stay as shipped.

#### Scenario: the KvK company page
- GIVEN the `kvk` example set is installed
- WHEN a user opens Ondernemingen and then Groenwerk Van Dijk B.V.
- THEN the list is titled Ondernemingen and lists companies from every place
- AND the company's breadcrumb reads Ondernemingen
- AND its header shows the pill Actief, the KVK number 90733105 and the line "ingeschreven" with the registration date
- AND the cards Kerngegevens, Vestigingen, Functionarissen and UBO's are drawn as the template draws them

#### Scenario: no overlay
- GIVEN `menu_overlay` is unset
- WHEN a user opens an organisation
- THEN the breadcrumb reads Organisations and the header is the shipped one
