# A pasted case link unfolds as the case card

## Why
OpenRegister's object reference provider is on main (openregister platform-reference-provider, handed over by or-11
on 5 Dec 2026 as 3.1): a link to an object pasted in Talk, Text or Deck unfolds as a card, and a schema says what that
card shows in `x-openregister-card` (a title property, up to three summary properties, an icon, an image).

## What changes
- The `case` schema declares `x-openregister-card: { titleProperty: title, summary: [identifier, deadline, assignee] }`,
  in the register fragment `lib/Settings/register.d/99-case-reference-card.json` (ADR-037), which moves the case
  schema to 1.81.0 so existing instances re-import the configuration.
- Dossiq registers no reference provider; no other schema declares a card.
