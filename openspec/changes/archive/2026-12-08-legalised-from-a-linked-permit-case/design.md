# Design: legalised from a linked permit case

1. **Two generic flags, no procedure words.** Whether a case type is a permit
   application, and whether a result granted it, cannot be read from free
   words (`category`, `genericDescription`). A boolean on each type says it
   once, as configuration; an organisation switches it on for its own permit
   case types and their granting results.
2. **Any relation counts.** A handler links the application to the
   enforcement case with whatever kind of relation fits; the derivation reads
   every linked case and keeps the strongest state (legalised, pending,
   refused).
3. **One endpoint for the card.** A facts widget reads one source, so the
   endpoint answers the inspection's own fields plus the legalisation. The
   field paths of the card stay as they were.
4. **404 for a case the reader cannot read.** The same answer as an unknown
   advice, so the endpoint does not reveal whether an advice exists.
