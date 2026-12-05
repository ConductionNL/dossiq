# Starting documents follow the house style

## Why

A starting document is copied onto a case as it ships. The besluitvorming package's Collegeadvies carries Gemeente
Zuiddrecht's logo, name and colours, so an organisation that runs the same case type in its own house style (the
municipality demo in Gemeente Baarn's style) opens an advice with another organisation's header. Every organisation
that uses a shipped starting document has the same problem.

## What changes

- A document type with a starting file may declare what that file carries of its organisation's house style
  (`startingFileStyle`): the organisation's name, extra texts that only fit that organisation, its colours as roles
  (primary, primary-hover, primary-light) and the part holding its logo.
- A new app setting `starting_documents_follow_house_style` (off by default). When on, a new starting document takes
  Nextcloud theming's name, primary colour and PNG logo in place of what the type declares. What theming leaves unset
  stays as the file has it; a file whose organisation already is theming's name keeps its name.
- The besluitvorming package's Collegeadvies declares its Zuiddrecht name, the demo note that names Zuiddrecht, its
  palette and its logo.

Off by default: an instance that never sets the switch files exactly the shipped bytes, as today.

## How a demo configures it

`occ config:app:set dossiq starting_documents_follow_house_style --value=1`, with theming's name, primary colour and a
PNG logo set (the workspace-demo style step sets all three for a style that is another organisation's).
