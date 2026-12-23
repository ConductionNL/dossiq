---
sidebar_position: 4
title: Connecting to GitHub
description: "Connect dossiq to GitHub through integriq: the configuration package, a GitHub App or a token, your settings, a dry run you open, publishing cases, conflicts, migrating and what to weigh first."
---

# Connecting to GitHub

Connect a GitHub organisation to dossiq once, and every issue in the repositories you pick becomes a case. Work on it in dossiq or on GitHub: both sides stay in step.

Integriq does the talking to GitHub. Dossiq holds the cases. The sync is configuration: integriq ships it as the package `github-issues`, and every poll, webhook delivery and write-back is a flow run you can open. What the sync does field by field is on the feature page [Sync issues with GitHub](../../Features/github-issue-sync.md). This page walks you through the setup, the move away from GitHub if you want one, and what to weigh before you start.

## Goal

By the end, your repositories sync with dossiq in both directions, you have checked a dry run, and you know how to switch the sync off again.

## Prerequisites

- Administrator role on the Nextcloud instance.
- Dossiq, OpenRegister and integriq installed.
- The case type package **Issues van Conduction**, installed once with `occ dossiq:package:install conduction-issues`.
- Owner rights on the GitHub organisation (or your personal account) that holds the repositories.
- Integriq and OpenRegister from the change `integrations-as-flow-configuration` (after 21 December 2026).
- A public address for your Nextcloud, if you want changes from GitHub straight away. See [Considerations](#considerations).

## What syncs, and in which direction

| From GitHub to the case | From the case to GitHub |
|---|---|
| A new issue becomes a new case. | Title, description, status and labels. |
| Title, text, labels, open or closed, assignees, milestone. | Closing the case closes the issue, when you linked that status. |
| Every comment becomes a note on the case. | A note marked **public** becomes a comment. |

A note is **internal** by default. An internal note never leaves dossiq.

## Steps

1. **Import the package.** Open **Integriq → Configurations** and choose **Import**. Pick the folder `configurations/github-issues` from integriq, or a zip of it. The preview lists what it adds. Confirm. Every flow arrives disabled, so the import starts no timer and accepts no webhook.

2. **Choose how integriq connects: an App or a token.** Both routes are configuration only. Take the GitHub App unless your organisation does not allow one.

   | | GitHub App (recommended) | Fine-grained token |
   |---|---|---|
   | Who writes on GitHub | the app's own bot | the token's owner |
   | Tokens | short-lived, minted per call, never stored | one long-lived token in the broker |
   | Access | installed per repository | every repository the token reaches |
   | Rate limits | higher | those of a personal account |
   | Webhook | comes with the app | an organisation webhook integriq registers |

   **The App.** Import `configurations/github-app` as well and set `registration.webhookFlow` on its source to `github-webhook`. Start the registration from the source. GitHub opens with every permission and the webhook filled in; confirm, and GitHub sends you back. Integriq stores the app id, the private key and the webhook secret in one broker credential: you never copy a key by hand. Install the app on your repositories. In the `github-webhook` flow, point the trigger's signature profile at the App credential with `secretSelector` `jsonMember:webhookSecret`. Give the App source the slug `github-api`, so the flows call it.

   **The token.** Create a fine-grained personal access token with read and write access to issues on the repositories in scope. A classic `ghp_` token is refused. Register it with the credential broker as `github-issues-token`, and a webhook secret of your choice as `github-issues-webhook-secret`. Set `configuration.webhook.variables.organisation` on the `github-api` source to your organisation. The token's owner needs the `admin:org_hook` permission for step 6.

3. **Add your settings.** Your values go in one mapping, `github-issues-settings`. Import your own settings on top, or open **Integriq → Mappings** and fill it in:

   | Setting | What to put there |
   |---|---|
   | `repositories` | the repositories in scope, as `owner/name` |
   | `labelCaseTypes` | a label to a case type, for example `bug` to your case type for bugs |
   | `defaultCaseType` | the case type for issues without such a label |
   | `userMap` | a GitHub login to a Nextcloud user |
   | `statusMap` | the case status that opens or closes an issue |
   | `botLogins` | the login of the app's bot, so its own comments do not come back as notes |

   Set the repository in the endpoint of the synchronization `github-issues` too, as `/repos/owner/name/issues`. Then set the trigger's **Run as user** on every flow with a timer, webhook or object trigger. Every setting is described in the package's README.

   Upgraded from the older sync? Run `occ maintenance:repair` after the import. It copies your old `issue_tracker_sync` settings into the package once, and removes the old keys after the first good run of `github-issues-poll`.

4. **Start with a dry run you open.** Open **OpenRegister → Flows → github-issues-poll** and choose **Dry run**. The flow reads GitHub and maps every issue, but writes nothing in dossiq or on GitHub. Open the run when it ends. Each step shows its counts: would create, would update, unchanged and failed. Check them against the issues you expect.

5. **Enable the flows.** When the plan looks right, enable the flows. The first real run brings in the issues of each repository. Changes to a case and public notes now go to GitHub through `github-case-outbound` and `github-note-outbound`. Neither answers a change the inbound flows just wrote, so nothing echoes back and forth.

6. **Let the webhook take over.** With the App, GitHub already sends its deliveries to `github-webhook`. With a token, run `github-org-webhook-ensure`, or click **Register webhook** on the `github-api` source. It registers the organisation webhook and keeps it in step daily. The 15-minute poll stays as a safety net for a delivery that went missing.

7. **Publish a case to a repository.** A case that starts in dossiq can become a new issue. Set its publication status to ready (`publicatie:klaar`), and `github-case-publish` takes it from there. To publish one case by hand, open that flow and run it with the case as input. Before anything goes out, the content scrub reads the case. A case with personal or client data, or a secret, is held back and tagged `publicatie:review-nodig`, with a redacted proposal. A reviewer checks it, and sets it to ready when it may go. A case already linked to an issue is never published twice. Use the saved views **Ready to publish** and **Publication needs review** to work through the queue.

## When both sides change the same field

The later change wins, on both sides. The other value is not lost: it goes into the case history as a conflict entry, with the field, both values and when each was made. Put it back by hand if the older value was the right one. The flow run of the write shows the conflict as well.

## Migrating from GitHub to dossiq

You can use the sync as a way to move off GitHub issues for good.

1. Run the sync until every repository is in, and every user's issues and comments are checked in dossiq.
2. Compare counts: issues per repository on GitHub against cases per repository in dossiq. The fidelity report from the Jira migration ([Connecting to Jira](05-connect-jira.md)) works the same way and shows what to check.
3. Switch the sync off: disable the flows of the package. With a token, disable the `github-api` source and run `github-org-webhook-ensure` once more to remove the webhook. The cases stay in dossiq. Uninstall the GitHub App on GitHub if nobody needs it any more.

Nothing is imported twice. Each case carries its issue's key (`github:owner/name#number`), so a second run finds the case and updates it.

## Considerations

- **Two-way.** GitHub syncs both ways. A change in dossiq lands on GitHub, which may be public. Jira, by contrast, only syncs into dossiq.
- **Webhooks need a public address.** GitHub tells integriq about a change at once, but only when it can reach your Nextcloud. Without a public address, the poll flow catches up every 15 minutes.
- **Rate limits.** GitHub limits how often an app may call it. Integriq waits when GitHub says so, so a large first run takes longer. It does not fail.
- **Users are matched by name and e-mail.** A comment from a GitHub user you did not link is filed under the sync's account, with the GitHub name in the note.
- **Attachments stay in Nextcloud.** Files on a case go to Nextcloud Files. They are never uploaded to GitHub.
- **Personal and client data.** Notes are internal unless you mark them public. Publishing a case always passes the content guard first.
- **Archived repositories** are read-only on GitHub. Changes made in dossiq cannot be written back to them.
- **What is not carried over.** Assignees and the milestone only go from GitHub to the case. Pull requests, project boards and GitHub Actions stay on GitHub.
- **Switching off and rolling back.** Disabling the flows stops all traffic and keeps every case. Enable them again, and the sync picks up from its cursor.

## Next steps

- Read [Sync issues with GitHub](../../Features/github-issue-sync.md) for every field the sync writes.
- Connect Jira as well: [Connecting to Jira](05-connect-jira.md).
