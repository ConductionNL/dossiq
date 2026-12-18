# Design

- `HouseStyleSource` reads the switch from dossiq's app config and, when on, theming's `name`, `primary_color` (or
  the older `color`) and the uploaded logo from theming's app data when `logoMime` is `image/png`. Unset values are
  empty, so Nextcloud's own defaults ("Nextcloud", its blue, its logo) never land in a document.
- `StartingDocumentStyler` rewrites an OOXML file (zip of XML parts) in a temporary copy:
  - texts: the declared extra texts, then the organisation's name, XML-escaped, in every `.xml` part, only when theming
    names another organisation;
  - colours: each declared six-digit value as a whole attribute value (`"3669A5"`) becomes its role's colour derived
    from the primary colour (primary; hover = 20 % black; light = 90 % white);
  - logo: the declared PNG part is replaced, and every drawing box with the old logo's aspect ratio is refitted so
    the new logo takes no more room than the old one (keeps the height for a narrower logo, the width for a wider one);
  - the saved preview image (`docProps/thumbnail.*`) is dropped, as it still shows the old style.
- `StartingDocuments::file` runs the styler only when the type declares a `startingFileStyle` and the switch is on.
- Schema: `documentType.startingFileStyle` (object), documentType 1.4.0 so instances re-import.

Not done: ODF starting files (no shipped one needs it), fonts, a non-PNG logo (SVG theming logos keep the file's).
