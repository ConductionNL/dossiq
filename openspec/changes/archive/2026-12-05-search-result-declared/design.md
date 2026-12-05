# Design: search-result-declared

## D-1. The case keeps the card's subline
OpenRegister writes a declared subline in place of the excerpt, and with no declared subline it uses the schema's
`x-openregister-card` summary. The case card already summarises number, deadline and handler, so the case declares
only its title and ordering date and the search line matches the card of a pasted link.

## D-2. No citizen service number in a result
A search result is shown in a list to anyone who may read the record. A person's result is their display name only;
`citizenServiceNumber` is neither title nor subline. An organisation's KvK number is a public registry number and
is its subline.

## D-3. Five schemas, the rest keep the derivation
The schemas a person searches for by name are declared. Records reached through their case (tasks, documents, roles,
terms) keep OpenRegister's derivation, which is unchanged for an undeclared schema.
