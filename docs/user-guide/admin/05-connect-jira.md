---
sidebar_position: 5
title: Connecting to Jira
description: "Bring Jira and Tempo into Nextcloud through integriq: API tokens in keepiq, the configuration package and your overlay, a dry run you open, webhooks, migrating and what to weigh first."
---

# Connecting to Jira

Keep Nextcloud in step with Jira and Tempo while you move off them. Every Jira issue becomes a dossiq case, every comment a note, and every Tempo worklog an hour in humaniq. When all data is in and checked, you switch the sync off and stop paying for Jira.

Integriq does the work. Dossiq, humaniq, pipelinq and shillinq hold the results. The sync runs one way only: it reads Jira and Tempo and never writes to them.

The sync is configuration, not code. Integriq ships it as the package `atlassian-jira-tempo`: sources, synchronizations, mappings and flows. Every poll, webhook delivery and reconcile is a flow run you can open, step by step.

:::note Versions
The package needs the integriq and OpenRegister releases of the change `integrations-as-flow-configuration` (after 21 December 2026). An older integriq ran the sync as a background job with its settings in app config; this page describes the flows that replace it.
:::

## Goal

By the end, integriq reads Jira and Tempo with tokens nobody can see, a dry run you opened shows what it will bring in, and you know how to compare counts and switch off.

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
   | `jira-cloud-webhook-secret` | `generic-bearer` | a long random value you make up; Jira signs its deliveries with it |
   | `tempo-cloud-webhook-secrets` | `generic-bearer` | any placeholder; integriq writes Tempo's shared secrets into it |

   Use exactly these names: the sources and the webhook flows look the credentials up by them. Allow only `integriq` to use them, and make them organisation credentials, so a scheduled flow can use them when nobody is signed in. Through the API, that is `POST /apps/openregister/api/credentials` with the name, the provider, `scope: "organisation"`, the secret and `allowedApps: ["integriq"]`. Integriq's page on the Jira and Tempo sync has the full request.

4. **Import the package.** Open **Integriq → Configurations** and choose **Import**. Pick the folder `configurations/atlassian-jira-tempo` from integriq, or a zip of it. The preview lists the sources, synchronizations, mappings and flows it adds or changes. Confirm. Every flow arrives disabled, so the import starts no timer and accepts no webhook.

5. **Add your organisation's values.** The package holds no value of any organisation. Yours go in one mapping, `jira-tempo-settings`: your Jira site, time zone, project keys, user map, case type and statuses, custom field ids and Tempo accounts. There are two ways to fill it.

   - **Import an overlay on top.** Conduction keeps its overlay in the private repository ConductionNL/jira-migration, folder `integriq-config/`. Import that folder the same way. It replaces `jira-tempo-settings` as a whole and adds your project keys to the JQL of the synchronizations `jira-issues` and `jira-issue-keys`.
   - **Edit the mapping.** Open **Integriq → Mappings → Jira and Tempo settings** and fill in the values. Then add `project in (KEY1, KEY2) AND` to the JQL of both synchronizations, so the sync reads only your projects.

   List archived projects too: the first run reads them, so their history is in Nextcloud before Jira goes. Integriq's page on the configuration packages lists every setting.

   Upgraded from the older sync? Run `occ maintenance:repair` after the import. It copies your old `jira_tempo_sync` settings and cursors into the package once. The old keys go after the first good run of `jira-issues-poll`. Secrets never move: register them as credentials, as in step 3.

6. **Point the sources at your Jira and set the run-as account.** Open **Integriq → Sources → Jira Cloud** and click **Edit source**. Set the location to your Jira address (`https://<site>.atlassian.net`) and the username to the e-mail address of the Jira account, then enable it. Open **Tempo Cloud** and enable it: its location is already filled in. Test both with **Actions → Test connection**. The Jira test passes only when Jira answers with an account. An expired Jira token does not answer with an error: Jira then reports no account and finds nothing, so "credential not accepted" here means you need a new token.

   Then open each flow with a timer or a webhook (`jira-issues-poll`, `tempo-worklogs-poll`, `jira-webhook`, `tempo-webhook`, `jira-reconcile`, `tempo-reconcile`, `webhooks-ensure`, and `crm-poll` and `strippenkaart-sync` when you use them). Set the trigger's **Run as user** to the account the sync writes as.

   ![The Jira Cloud source in integriq](/screenshots/tutorials/admin/05-connect-jira-02.png)

   ![The Tempo Cloud source in integriq](/screenshots/tutorials/admin/05-connect-jira-03.png)

7. **Start with a dry run you open.** Open **OpenRegister → Flows → jira-issues-poll** and choose **Dry run**. The flow reads Jira and maps every issue, but writes nothing: no case, note, follower or contract. Open the run when it ends. Each step shows its counts: would create, would update, unchanged and failed. Check them against Jira, then do the same with `tempo-worklogs-poll` for the hours. A step with failures shows the item and the reason, so you fix the setting before anything is written.

8. **Enable the flows, then let the webhooks take over.** When the dry run matches, enable the flows. The first real run brings in the history since the cursor, archived projects included. That can take hours on a large Jira. Then run `webhooks-ensure`, or click **Register webhook** on each source. It registers one webhook in Jira, filtered on your projects, and one Tempo subscription per worklog event. From then on Jira and Tempo report every change as it happens, and both feed the same steps the poll uses. Set `webhooksActive` to `true` in `jira-tempo-settings`: the poll then runs only when the last one is more than a day old, as a safety net for anything a delivery missed. `webhooks-ensure` runs daily and registers again when your projects or your address change.

## Migrating from Jira

1. Run the sync until every user's data is in and checked. Ask each team to open their own cases and hours, and to report what is missing.
2. Compare counts. The fidelity report lists every kind of Jira data, how much Jira holds, and where it lands in Nextcloud. It also says whether each kind is carried in full, carried in a simpler form, or left behind on purpose. Every gap needs a reason in the report, or it is a bug to fix before you go on.
3. Switch the sync off: disable the flows of the package, then disable both sources and run `webhooks-ensure` once more. Integriq removes its webhook from Jira and its subscriptions from Tempo. Delete the credentials, revoke the tokens in Atlassian and Tempo, then cancel Jira and Tempo.

Nothing is imported twice. Every object gets an id made from its Jira key, so a second run finds the same case, note or hour and updates it. A rerun after a fix changes only what the fix changed.

## Considerations

- **One-way.** Jira and Tempo only sync into Nextcloud. Change a case in dossiq, and Jira does not hear about it. GitHub, by contrast, syncs both ways: see [Connecting to GitHub](04-connect-github.md).
- **Webhooks need a public address.** Jira and Tempo must reach your Nextcloud. On a test instance without one, the poll flows are the only sync, every 15 minutes.
- **Rate limits.** Jira and Tempo limit how often you may call them. When they ask integriq to wait, the source pauses, and a read that stops early leaves the cursor where it was. A backfill takes longer instead of losing data.
- **Users are matched through a map.** Reporters, assignees and watchers are linked through `userMap` in `jira-tempo-settings`, from Atlassian account id to Nextcloud user. A Jira user who is not in the map is linked to no account: add them and the next change to the issue links them. CRM leads and tickets match assignees by e-mail address or display name, and leave the assignee empty when nothing matches.
- **Restricted issues stay behind.** A Jira issue with an issue restriction gets no case, because every user with access to cases could open it. The upsert flow filters them out before any write; handle them by hand.
- **Attachments go to Nextcloud Files.** They are stored with the case, never on GitHub or any other public place.
- **Personal and client data.** Jira often holds client names, and sometimes a BSN, an IBAN or a password pasted in a comment. CRM projects pass a scrub that removes secrets, key material and personal numbers before anything is written. A case only goes public through the content scrub: see step 7 in [Connecting to GitHub](04-connect-github.md#steps).
- **Archived projects** are part of the backfill. The sync reads them as they are, without unarchiving them.
- **What is not carried over.** Jira boards, sprints, filters, dashboards and automation rules stay behind. Rebuild what you need as saved views and flows in Nextcloud. [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md) goes through each of them.
- **Deleted in Jira.** An issue deleted in Jira is never deleted in dossiq. The weekly flow `jira-reconcile` gives its case the status *removed in Jira*, so you can see it went.
- **Switching off and rolling back.** Disabling the flows stops all traffic and keeps every object. Enable them again, and the sync picks up from its cursor. Jira itself was never changed, so you can always go back to it.

## Next steps

- See where each kind of Jira data lands: [Jira to dossiq: what maps to what](06-jira-mapping.md).
- Plan what replaces boards, filters and automation: [Jira to dossiq: dashboards, filters, boards, automation and permissions](07-jira-beyond-issues.md).
- Connect GitHub as well: [Connecting to GitHub](04-connect-github.md).
- Set up your case types for the issues you bring in: [Configure case types](01-configure-case-types.md).
