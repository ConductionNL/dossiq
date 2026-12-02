# Proposal: portal-message-names-sender-and-case

## Why

portaliq's message page (change a-resident-opens-one-message T11, board MessageDetail) writes "Van {sender}, over zaak {nummer}" and a case card with "Naar uw zaak". It reads the sender from the field an inbox collection names in `senderRoleField`, the case number from `aboutField`, and builds the case link from `recordField` and `recordCollection`. dossiq's `berichten` named none, so the page fell back to the menu group's label and showed no case card.

## What changes

The citizen inbox declares `senderRoleField: senderName`, `aboutField: caseReference`, `recordField: caseId` and `recordCollection: mijnZaken`. All three fields are already projected.
