# Mail parties in the register

## Why

The mail parties report (REQ-WRR-004) counts senders, recipients and domains by reading the
`provenance.mail` block of every collected document and tallying it in app code
(`Service/CaseDocuments/MailPartiesReport`). To let the report engine compute, export and
schedule those figures, as the other reports do, the parties have to be objects of their own in
the register, one per party of a mail, that the engine can group and count.

Story: ConductionNL/dossiq#11266 (split from #10443). The engine template that reads these
objects is #11267.

## What changes

- A `mailParty` schema ships in a register fragment (`lib/Settings/register.d/99-mail-party.json`):
  case, document, role (`sender`, `recipient`, `copied`, `unreadable`), address, domain, sentAt.
- `MailPartyRecords` writes the parties of one mail, once: a mail whose parties are already stored
  is left alone. It copies addresses, their domain and the Date header, nothing else.
- Collecting a mail onto a case (`CaseFileCollector`) writes its parties through it.
- The repair step `CarryMailPartiesIntoRegister` writes the parties of mail collected before the
  schema existed, once per version behind the app config key `mail_parties_carried`, as the system.

## Impact

- The report itself still reads `provenance.mail`; moving it onto the engine is #11267.
- No secret, token or password is copied: only header addresses and the date leave the provenance.
