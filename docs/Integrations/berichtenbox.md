---
title: Berichtenbox
sidebar_position: 6
---

# Berichtenbox

You send a resident a letter in their Mijn Overheid Berichtenbox, straight from the case. The letter is listed on the case, and you see whether it arrived.

## What it does for you

Open a case whose requester has a digital post address. Among the header actions you find **Send digital post**. It opens a dialog to write the letter, with an optional attachment.

- **Checked before it goes.** Dossiq checks the citizen service number (BSN) with the eleven test. The subject and body must not be empty. The body must be plain text.
- **Listed on the case.** Every message sent for a case is listed with it.
- **Delivery comes back.** Integriq reports each status change, a failure included. The case tells "sent" and "delivered" apart.
- **Refusals in plain words.** When the provider refuses, the dialog shows its own reason. You learn which credential is missing, not just that sending failed.

The Berichtenbox has no read status. Dossiq therefore does not claim one.

## What it needs

**In Integriq:** a digital post source. Integriq sends the letter over that source to Mijn Overheid.

**In Dossiq:** the name of that source. An administrator sets it on the command line:

```bash
occ config:app:set dossiq digital_post_source --value <slug>
```

Replace `<slug>` with the slug of the Integriq digital post source.

## When it is absent

- **No source set, or no Integriq.** A send is refused with the code `provider-not-configured`. The message is recorded as not sent, and the case records why. Dossiq never pretends a send went out.
- **A test adapter is set.** When the key `berichtenbox_adapter` names the mock adapter, a send seems to succeed. No message reaches Mijn Overheid. The Integrations page then shows the Berichtenbox row as simulated. Clear the key to get the Integriq adapter back.

## Read more

- [Integriq and the Integrations page](integriq.md)
- [BRP and KvK](brp-and-kvk.md)
