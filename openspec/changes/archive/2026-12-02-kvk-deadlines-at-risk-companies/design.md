# Design

The set's pattern is company as requester, people as roles (Groenwerk, Kwakkel, Nordlicht, Klusbedrijf). The two
person-requested cases were the exception. Keeping the persons as roles keeps the balie story (Fenna at the counter)
and Joris on the case. `initiatorSourceId` is written with the same cast value the kvkCompany row carries as
`kvkNumber`, so RequesterProjection's rewrite on save produces an identical value (no proof mismatch). No code change.
