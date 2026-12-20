---
sidebar_position: 5
title: Connecting to Jira
description: "Bring Jira and Tempo into Nextcloud through integriq: API tokens in keepiq, sources, webhook, backfill with archived projects, what lands where, dry run, migrating and what to weigh first."
---

# Connecting to Jira

Keep Nextcloud in step with Jira and Tempo while you move off them. Every Jira issue becomes a dossiq case, every comment a note, and every Tempo worklog an hour in humaniq. When all data is in and checked, you switch the sync off and stop paying for Jira.

Integriq does the work. Dossiq, humaniq, pipelinq and shillinq hold the results. The sync runs one way only: it reads Jira and Tempo and never writes to them.

:::note Being built
The Jira and Tempo sync is integriq change `jira-tempo-sync`. Screens may still differ from the screenshots on this page until it is released.
:::

## Goal

By the end, integriq reads Jira and Tempo with tokens nobody can see, a dry run shows what it will bring in, and you know how to compare counts and switch off.

## Prerequisites

- Administrator role on the Nextcloud instance.
- Dossiq, OpenRegister, integriq, keepiq and humaniq installed. Add pipelinq and shillinq if you bring in CRM projects and strippenkaarten.
- The case type package **Issues van Conduction**, installed once with `occ dossiq:package:install conduction-issues`.
- A Jira site administrator account, and a Tempo administrator.
- A public address for your Nextcloud, for the webhook. See [Considerations](#considerations).

## What lands where

| From | Lands in | As |
|---|---|---|
| Jira issue | dossiq | A case of type **Issue**, numbered with the Jira key |
| Jira comment | dossiq | A note on that case |
| Tempo worklog | humaniq | A time entry, linked to the case by its Jira key |
| Leave registered in Tempo | humaniq | A leave request |
| CRM, BEHEER and ISO projects | pipelinq | Leads, tickets and service agreements |
| Strippenkaarten | shillinq | A strippenkaart with its consumption |

Hours keep where they came from: the Tempo account, the customer and the WBSO attribute.

For every Jira field, status, link and attachment, [Jira to dossiq: what maps to what](06-jira-mapping.md) says where it lands and what you configure for it.

## Steps

1. **Create the Jira API token.** Sign in as the Jira administrator and open [id.atlassian.com/manage-profile/security/api-tokens](https://id.atlassian.com/manage-profile/security/api-tokens). Click **Create API token**, name it `integriq`, and copy it once. Keep the e-mail address of this account at hand: Jira wants both.

2. **Create the Tempo API token.** In Jira, open **Tempo → Settings → API integration**. Create a new token that may read worklogs, accounts and plans, and copy it once.

3. **Store both tokens in keepiq.** Register them with OpenRegister's credential broker. Keepiq holds them, and integriq may only inject them into its own calls. Nobody reads a token back: not on a screen, not in a log.

   | Credential | Provider | Secret | Readable setting |
   |---|---|---|---|
   | Jira | `generic-basic` | the Jira token | the e-mail address |
   | Tempo | `generic-bearer` | the Tempo token | |

   Allow only `integriq` to use them. Through the API, that is `POST /apps/openregister/api/credentials` with the provider, the secret and `allowedApps: ["integriq"]`. Integriq's page on the Jira and Tempo sync has the full request.

   ![A credential stored in keepiq](/screenshots/tutorials/admin/05-connect-jira-01.png)

4. **Enable the sources.** Integriq ships two sources, switched off: **Jira Cloud** and **Tempo Cloud**. Open each one, fill in your Jira address (`https://<site>.atlassian.net`), and pick the credential you just stored. Test the connection: integriq checks that the token signs in as the right account.

   ![The Jira Cloud source in integriq](/screenshots/tutorials/admin/05-connect-jira-02.png)

5. **Choose the projects.** Tick the Jira projects that sync. Archived projects count too: the first run reads them, so their history is in Nextcloud before Jira goes.

6. **Start with a dry run.** The sync starts with **Dry run** on. It reads everything and writes down per run how many cases, notes, hours and leave requests it would create or change. It writes nothing. Check the counts against Jira. When they match, switch dry run off.

   ![The dry run counts](/screenshots/tutorials/admin/05-connect-jira-03.png)

7. **Let the backfill run.** The first real run brings in all history, archived projects included. That can take hours on a large Jira. After that, integriq registers a webhook in Jira. Jira then reports every new issue, comment and worklog as it happens, so there is no schedule to wait for. A nightly pass catches anything a webhook missed. Tempo hours that Tempo does not report by webhook are fetched every 15 minutes.

## Migrating from Jira

1. Run the sync until every user's data is in and checked. Ask each team to open their own cases and hours, and to report what is missing.
2. Compare counts. The fidelity report lists every kind of Jira data, how much Jira holds, and where it lands in Nextcloud. It also says whether each kind is carried in full, carried in a simpler form, or left behind on purpose. Every gap needs a reason in the report, or it is a bug to fix before you go on.
3. Switch the sync off: disable both sources. Integriq removes its webhook from Jira. Then cancel Jira and Tempo.

Nothing is imported twice. Every object gets an id made from its Jira key, so a second run finds the same case, note or hour and updates it. A rerun after a fix changes only what the fix changed.

## Considerations

- **One-way.** Jira and Tempo only sync into Nextcloud. Change a case in dossiq, and Jira does not hear about it. GitHub, by contrast, syncs both ways: see [Connecting to GitHub](04-connect-github.md).
- **Webhooks need a public address.** Jira must reach your Nextcloud. On a test instance without one, the nightly pass is the only sync.
- **Rate limits.** Jira and Tempo limit how often you may call them. Integriq waits when they ask, so a backfill takes longer instead of failing.
- **Users are matched by e-mail.** A Jira user whose e-mail address has no Nextcloud account keeps their name on the case, note or hour, filed under the sync's account. Create the missing accounts and rerun to link them.
- **Attachments go to Nextcloud Files.** They are stored with the case, never on GitHub or any other public place.
- **Personal and client data.** Jira often holds client names, and sometimes a BSN, an IBAN or a password pasted in a comment. CRM projects pass a scrub that removes secrets, key material and personal numbers before anything is written. A case only goes public through the content guard: see step 6 in [Connecting to GitHub](04-connect-github.md#steps).
- **Archived projects** are part of the backfill. The sync reads them as they are, without unarchiving them.
- **What is not carried over.** Jira boards, sprints, filters, dashboards and automation rules stay behind. Rebuild what you need as saved views and flows in Nextcloud. [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md) goes through each of them.
- **Deleted in Jira.** An issue deleted in Jira is never deleted in dossiq. The case gets the status *removed in Jira*, so you can see it went.
- **Switching off and rolling back.** Disabling the sources stops all traffic and keeps every object. Enable them again, and the sync picks up from where it stopped. Jira itself was never changed, so you can always go back to it.

## Next steps

- See where each kind of Jira data lands: [Jira to dossiq: what maps to what](06-jira-mapping.md).
- Plan what replaces boards, filters and automation: [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md).
- Connect GitHub as well: [Connecting to GitHub](04-connect-github.md).
- Set up your case types for the issues you bring in: [Configure case types](01-configure-case-types.md).
