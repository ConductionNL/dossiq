# Design: search-result-records

## D-1. No citizen service number in a result
A search result is listed to anyone who may read the record. A person's result is their display name only;
`citizenServiceNumber` is neither title nor subline. An organisation's KvK number is a public registry number and is
its subline.

## D-2. A decision keeps the excerpt
A decision has no short text property that reads well under its title, so it declares no subline and OpenRegister
keeps the matched passage there.

## D-3. The rest keep the derivation
Records reached through their case (tasks, documents, roles, terms) stay undeclared; OpenRegister's derivation is
unchanged for them.
