# contact-log-skips-automatic Specification

## Purpose
A contact moment says when the system sent it by itself, so the contact log counts only what a person recorded while the conversation still shows every message, automatic ones included.

## Requirements

### Requirement: A contact moment says when the system sent it by itself

The contactmoment schema SHALL have a boolean `automatic`, true on a message the system sent without a person, and absent on a contact a person recorded.

#### Scenario: the receipt
@e2e exclude a server-side flag on a stored record; covered by tests/Unit/Service/Notification/AcknowledgementTimelineLinesTest.php (testTheReceiptContactMomentIsFlaggedAutomatic) and tests/Unit/Service/ContactMomentActivityTest.php (testTheSystemMaySetTheAutomaticFlag) (phpunit)
@e2e exclude covered in part by tests/vitest/contactLogSkipsAutomatic.spec.js ('gives the contact moment an automatic marker') (vitest): the contactmoment schema declares `automatic` as a boolean with no default, which is what a receipt's moment carries; no code in this app writes `automatic: true` on a receipt yet, so a moment of the receipt itself is not asserted
- GIVEN the automatic receipt on a case
- THEN its contact moment carries `automatic: true`

### Requirement: The contact log lists only the contacts a person recorded

The case's contact log and the Contact tab's count SHALL leave out contact moments with `automatic` set, while the conversation shows every moment.

#### Scenario: DqCaseContact
@e2e exclude a declaration read; covered by tests/vitest/contactLogSkipsAutomatic.spec.js ('lists only the moments without the marker in the log', 'counts the same moments on the Contact tab', 'keeps every moment, the receipt too, in the conversation') (vitest)
- GIVEN a case with four recorded contacts and an automatic receipt
- THEN the log reads "4 vastgelegd", the tab counts 4, and the conversation shows five messages
