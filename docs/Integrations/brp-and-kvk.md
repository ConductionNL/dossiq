---
title: BRP and KvK
sidebar_position: 5
---

# BRP and KvK

You find the right person or company when you open a case. Type a citizen service number (BSN) or a Kamer van Koophandel (KvK) number in the requester picker. Dossiq looks it up for you.

## What it does for you

### A person by BSN

A person's details come from the Basisregistratie Personen (BRP), the national person register. The lookup works in two steps:

1. Dossiq first looks in its own register for people it already knows.
2. When nobody is found, it asks the connected BRP. A person found there is taken over into the register.

A BSN lookup is guarded. Only users with the customer contact centre (KCC) role may look a citizen up. Dossiq records every lookup, answered or refused.

### A company by KvK number

A company lookup takes an eight-digit KvK number. It follows the same two steps: the register first, then the connected company registry.

### Conflict-of-interest check

A mandate decision may not be taken by a relative of the applicant. Dossiq checks this by reading the case worker's family relations from the BRP. That read goes through Integriq.

### Permit requests from the Omgevingsloket

A permit request from the Omgevingsloket names its applicant. Dossiq looks that person up when it opens the case. See [DSO verzoeken](dso.md).

## What it needs

**For the BSN and KvK lookups:** a person or company registry connected in OpenRegister, or Integriq with a BRP or KvK source. Dossiq asks OpenRegister's BRP and KvK lookups first. When OpenRegister has none connected, it asks Integriq's BRP or KvK source. Either way the person or company is taken over into the register the same way.

**For the conflict-of-interest check:** a BRP source in Integriq, built from the Haal Centraal BRP template. An administrator sets `relationFields` on that source.

**In Dossiq:** the KCC role for the users who look citizens up.

## When it is absent

- **No person registry connected, in OpenRegister or Integriq.** The picker says: "No person registry is connected, so only people already known here are found."
- **No company registry connected, in OpenRegister or Integriq.** The picker says: "No company registry is connected, so only companies already known here are found."
- **No relation fields on the BRP source.** The conflict-of-interest read stays off. The Integrations page says so on the BRP row.
- **A failed lookup during DSO intake.** The case still opens. It is flagged "Awaiting manual initiator linking".

On the Integrations page, the KvK row reads as not available. That row describes a KvK client inside Dossiq, which does not exist. The picker's lookup goes through OpenRegister, or through Integriq when OpenRegister has no registry connected.

## Test data

Dossiq ships fictitious test people and companies in its register. Their fields follow the Haal Centraal BRP and KvK Zoeken naming. The test companies are the fictitious ones KvK itself publishes.

## Read more

- [Integriq and the Integrations page](integriq.md)
