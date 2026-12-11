# Design: case-lifecycle-end

## D-1. The status row decides
`statusType.isFinal` is the flag dossiq's own close reads; pointing OpenRegister at the same flag keeps one answer to
"is this case over".

## D-2. No retention annotation
`x-openregister-archival` is read both by the nomination and by the retention sweep that deletes expired rows. A case
is archival and is never deleted outside a destruction list (cases-are-archival-no-delete), so the case declares none.
