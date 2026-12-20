---
sidebar_position: 5
title: Connecting to Jira
description: "Bring Jira and Tempo into Nextcloud through integriq: API tokens in keepiq, sources, webhook, backfill with archived projects, what lands where, dry run, migrating and what to weigh first."
---

# Connecting to Jira

Keep Nextcloud in step with Jira and Tempo while you move off them. Every Jira issue becomes a dossiq case, every comment a note, and every Tempo worklog an hour in humaniq. When all data is in and checked, you switch the sync off and stop paying for Jira.

Integriq does the work. Dossiq, humaniq, pipelinq and shillinq hold the results. The sync runs one way only: it reads Jira and Tempo and never writes to them.

:::note Versions
The Jira and Tempo sync is in integriq from the release after 20 December 2026 (change `jira-tempo-sync`). Webhook deliveries also need an OpenRegister that checks a signature without a user session; with an older one, the background job keeps the sync going on its own.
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

1. **Create the Jira API token.** Sign in as the account the sync reads as and open [id.atlassian.com/manage-profile/security/api-tokens](https://id.atlassian.com/manage-profile/security/api-tokens). Click **Create API token**, name it `integriq`, and copy it once. Keep the e-mail address of this account at hand: Jira wants both. The account needs browse access to every project you sync, and must be a Jira administrator for integriq to register its webhook.

2. **Create the Tempo API token.** In Jira, open **Tempo → Settings → API integration**. Create a new token that may read worklogs and work attributes, and copy it once.

3. **Store both tokens in keepiq.** Register them with OpenRegister's credential broker. Keepiq holds them, and integriq may only inject them into its own calls. Nobody reads a token back: not on a screen, not in a log.

   | Name | Provider | Secret |
   |---|---|---|
   | `jira-cloud-api-token` | `generic-basic` | the Jira token only, not the e-mail address |
   | `tempo-cloud-api-token` | `generic-bearer` | the Tempo token |

   Use exactly these names: the sources look the credentials up by them. Allow only `integriq` to use them, and make them organisation credentials, so the background job can use them when nobody is signed in. Through the API, that is `POST /apps/openregister/api/credentials` with the name, the provider, `scope: "organisation"`, the secret and `allowedApps: ["integriq"]`. Integriq's page on the Jira and Tempo sync has the full request.

   ![A credential stored in keepiq](/screenshots/tutorials/admin/05-connect-jira-01.png)

4. **Enable the sources.** Integriq ships two sources, switched off: **Jira Cloud** and **Tempo Cloud**. Open **Integriq → Sources → Jira Cloud**. Set the location to your Jira address (`https://<site>.atlassian.net`) and the username to the e-mail address of the Jira account, then enable it. Open **Tempo Cloud** and enable it: its location is already filled in. Test both. The Jira test passes only when Jira answers with an account. An expired Jira token does not answer with an error: Jira then reports no account and finds nothing, so "credential not accepted" here means you need a new token.

   ![The Jira Cloud source in integriq](/screenshots/tutorials/admin/05-connect-jira-02.png)

   ![The Tempo Cloud source in integriq](/screenshots/tutorials/admin/05-connect-jira-03.png)

5. **Choose the projects.** The sync's settings are one value in integriq's app config, `jira_tempo_sync`, which an administrator sets with `occ config:app:set integriq jira_tempo_sync`. List the Jira project keys under `projects`; leave it empty to read every project the account can see. Archived projects count too: the first run reads them, so their history is in Nextcloud before Jira goes. Set `caseType` to the Issue case type, and map Jira accounts to Nextcloud users under `userMap`. Integriq's page on the Jira and Tempo sync lists every setting.

6. **Start with a dry run.** Set `enabled` to `true`. The sync starts with `dryRun` on: every 15 minutes it reads and maps everything and compares it with what is stored, but writes nothing. The Nextcloud log line `jira-tempo-sync.run` holds the counts per read: created, updated, unchanged and failed, never values. Check them against Jira. When they match, set `dryRun` to `false`.

7. **Let the backfill run, then the webhooks take over.** The first real run brings in the history since the last import, archived projects included. That can take hours on a large Jira. Store one more credential with a long random webhook secret, and put its id in the settings as `webhookSecret`. Then integriq registers a webhook in Jira itself, filtered on your projects, and Jira reports every change to an issue, comment or worklog as it happens. For Tempo, store a credential with any placeholder value and put its id under `tempoWebhookSecret`: integriq registers the Tempo subscriptions and writes their shared secrets into it. Once the webhooks are registered, the background job reads Jira and Tempo once a day, as a safety net for anything a delivery missed. Until then it reads them every 15 minutes.

## Migrating from Jira

1. Run the sync until every user's data is in and checked. Ask each team to open their own cases and hours, and to report what is missing.
2. Compare counts. The fidelity report lists every kind of Jira data, how much Jira holds, and where it lands in Nextcloud. It also says whether each kind is carried in full, carried in a simpler form, or left behind on purpose. Every gap needs a reason in the report, or it is a bug to fix before you go on.
3. Switch the sync off: set `enabled` to `false` in `jira_tempo_sync`, then disable both sources. Integriq removes its webhook from Jira and its subscriptions from Tempo. Delete the credentials, revoke the tokens in Atlassian and Tempo, then cancel Jira and Tempo.

Nothing is imported twice. Every object gets an id made from its Jira key, so a second run finds the same case, note or hour and updates it. A rerun after a fix changes only what the fix changed.

## Considerations

- **One-way.** Jira and Tempo only sync into Nextcloud. Change a case in dossiq, and Jira does not hear about it. GitHub, by contrast, syncs both ways: see [Connecting to GitHub](04-connect-github.md).
- **Webhooks need a public address.** Jira and Tempo must reach your Nextcloud. On a test instance without one, the background job is the only sync, every 15 minutes.
- **Rate limits.** Jira and Tempo limit how often you may call them. When they ask integriq to wait, the run stops and the next run reads the same window again, so a backfill takes longer instead of losing data.
- **Users are matched through a map.** Reporters, assignees and watchers are linked through `userMap`, from Atlassian account id to Nextcloud user. A Jira user who is not in the map is linked to no account: add them and the next change to the issue links them. CRM leads and tickets match assignees by e-mail address or display name, and leave the assignee empty when nothing matches.
- **Restricted issues stay behind.** A Jira issue with an issue restriction gets no case, because every user with access to cases could open it. The run counts these as `restricted`; handle them by hand.
- **Attachments go to Nextcloud Files.** They are stored with the case, never on GitHub or any other public place.
- **Personal and client data.** Jira often holds client names, and sometimes a BSN, an IBAN or a password pasted in a comment. CRM projects pass a scrub that removes secrets, key material and personal numbers before anything is written. A case only goes public through the content guard: see step 6 in [Connecting to GitHub](04-connect-github.md#steps).
- **Archived projects** are part of the backfill. The sync reads them as they are, without unarchiving them.
- **What is not carried over.** Jira boards, sprints, filters, dashboards and automation rules stay behind. Rebuild what you need as saved views and flows in Nextcloud. [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md) goes through each of them.
- **Deleted in Jira.** An issue deleted in Jira is never deleted in dossiq. A weekly check gives its case the status *removed in Jira*, so you can see it went.
- **Switching off and rolling back.** Switching the sync off stops all traffic and keeps every object. Switch it on again, and the sync picks up from where it stopped. Jira itself was never changed, so you can always go back to it.

## Next steps

- See where each kind of Jira data lands: [Jira to dossiq: what maps to what](06-jira-mapping.md).
- Plan what replaces boards, filters and automation: [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md).
- Connect GitHub as well: [Connecting to GitHub](04-connect-github.md).
- Set up your case types for the issues you bring in: [Configure case types](01-configure-case-types.md).
