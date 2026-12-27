# Case page shows the fields its case type adds

A case carries values for the fields its case type defines (an Issue case holds repository, issue number, issue URL and tracker status), but no card on the case page reads them. The Zaakgegevens card now shows them as rows after the standard ones, labelled by their definition.

## What changes

- The `case-core` data widget on `CaseDetail` sets `showExtendsFormFields`. nextcloud-vue's data widget reads the `x-openregister-extends-form` declaration the create form already uses, loads the case type's property definitions and draws each answered one as a read-only row.
- A case type without fields shows only the standard rows.

Needs the nextcloud-vue release that carries `showExtendsFormFields` (ConductionNL/nextcloud-vue#3720); on an older release the key is ignored and the card is as before.
