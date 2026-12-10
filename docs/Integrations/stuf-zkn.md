---
title: StUF-ZKN
sidebar_position: 7
---

# StUF-ZKN

Some municipal systems still exchange cases over StUF-ZKN, the older SOAP standard for case data (Standaard Uitwisseling Formaat, Zaken). Dossiq keeps working with them while you move to the [ZGW APIs](zgw-apis.md).

## What it does for you

### Sending cases to another case system

Dossiq can send case data to another case system through a municipal broker. Each endpoint has its own settings and its own health status.

Integriq builds and sends the actual StUF messages. Dossiq asks Integriq to send, and keeps how its fields map to the other system. When a message fails for good, Dossiq tells the administrators.

### Answering questions from older systems

An older back-office system can ask for a case by its number, or for a person by BSN. Integriq receives the question and checks the sender. Dossiq answers from its cases. Each case carries the case type code the endpoint maps it to.

A connected system can also write a case or a document. That write arrives through Integriq too. Dossiq carries it out as its background service account.

Dossiq answers only for an Integriq source that one of its StUF endpoints names. A question from any other source stays unanswered.

## What it needs

**In Integriq:** a StUF source for each broker or system. Integriq holds the broker credentials, encrypted. It also handles the secure transport, retries and the circuit breaker.

**In Dossiq:** the StUF endpoints. Open the administration settings, tab **Advanced**, section **StUF-ZKN endpoints**. Each endpoint names its Integriq source and the case type mappings. The section shows each endpoint's health.

The platform operator manages the endpoints, credentials and certificates.

## When it is absent

- **No endpoint for a source.** Questions from that source stay unanswered.
- **No Integriq.** No StUF message goes in or out. Dossiq serves no StUF route of its own.
- **The case store cannot be read.** Dossiq leaves the question unanswered. It never answers with an empty result that looks like "no cases".

## Read more

- [ZGW APIs](zgw-apis.md)
- [Integriq and the Integrations page](integriq.md)
