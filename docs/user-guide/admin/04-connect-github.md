---
sidebar_position: 4
title: Connecting to GitHub
description: "Connect dossiq to GitHub through integriq: one-click GitHub App, repositories, label to case type, publishing cases, conflicts, dry run, migrating and what to weigh first."
---

# Connecting to GitHub

Connect a GitHub organisation to dossiq once, and every issue in the repositories you pick becomes a case. Work on it in dossiq or on GitHub: both sides stay in step.

Integriq does the talking to GitHub. Dossiq holds the cases. What the sync does field by field is on the feature page [Sync issues with GitHub](../../Features/github-issue-sync.md). This page walks you through the setup, the move away from GitHub if you want one, and what to weigh before you start.

## Goal

By the end, your repositories sync with dossiq in both directions, you have checked a dry run, and you know how to switch the sync off again.

## Prerequisites

- Administrator role on the Nextcloud instance.
- Dossiq, OpenRegister and integriq installed.
- The case type package **Issues van Conduction**, installed once with `occ dossiq:package:install conduction-issues`.
- Owner rights on the GitHub organisation (or your personal account) that holds the repositories.
- A public address for your Nextcloud, if you want changes from GitHub straight away. See [Considerations](#considerations).

## What syncs, and in which direction

| From GitHub to the case | From the case to GitHub |
|---|---|
| A new issue becomes a new case. | Title, description, status and labels. |
| Title, text, labels, open or closed, assignees, milestone. | Closing the case closes the issue, when you linked that status. |
| Every comment becomes a note on the case. | A note marked **public** becomes a comment. |

A note is **internal** by default. An internal note never leaves dossiq.

## Steps

1. **Open integriq's connections.** Go to **Administration settings → Integriq**, tab **Connections**. The GitHub App section shows whether a connection exists.

   ![The Connections tab in integriq](/screenshots/tutorials/admin/04-connect-github-01.png)

2. **Create the GitHub App with one click.** Choose the owner: an organisation (type its name) or your personal account. Keep the suggested app name or change it. Click **Create GitHub App**. GitHub opens with every permission and the webhook already filled in. Confirm there, and GitHub sends you back to integriq. Integriq stores the app's private key in the credential broker: you never copy a key by hand.

   ![Create GitHub App](/screenshots/tutorials/admin/04-connect-github-02.png)

3. **Install the app.** Back in integriq, click **Install** and pick the repositories the app may read. Integriq then tests the connection and shows the result. Prefer a hand-made app? Take the manual route on the same tab and upload the app's `.pem` file. The steps for that route are on integriq's page [Connect GitHub with a GitHub App](https://github.com/ConductionNL/integriq/blob/main/docs/features/github-app-connection.md).

   ![The connection test after Install](/screenshots/tutorials/admin/04-connect-github-03.png)

4. **Choose repositories and case types.** In the section **Issue sync**, tick the repositories that sync. Link labels to case types, for example `bug` to your case type for bugs, and choose a case type for issues without such a label. Link GitHub names to Nextcloud users, and pick the case status that closes an issue. Every setting is described on integriq's page [Issue tracker sync](https://github.com/ConductionNL/integriq/blob/main/docs/features/issue-tracker-sync.md).

   ![Repositories and label to case type](/screenshots/tutorials/admin/04-connect-github-04.png)

5. **Start with a dry run.** Switch on **Dry run** and save. The sync now only writes down what it would do, in the Nextcloud log. Nothing changes in dossiq or on GitHub. Read the log, and when the plan looks right, switch dry run off. The first real run brings in the open issues of each repository.

   ![Dry run switched on](/screenshots/tutorials/admin/04-connect-github-05.png)

6. **Publish a case to a repository.** A case that starts in dossiq can become a new issue. Select one or more cases on the **Cases** page and choose **More → Publish to GitHub**. Before anything goes out, the content guard reads the case. A case with personal or client data, or a secret, is held back and tagged `publicatie:review-nodig`. A reviewer checks it, and sets it to ready (`publicatie:klaar`) when it may go. The notice tells you how many cases were published, held for review or skipped. Use the saved views **Ready to publish** and **Publication needs review** to work through the queue.

   ![Publish to GitHub from the case list](/screenshots/tutorials/admin/04-connect-github-06.png)

## When both sides change the same field

The later change wins, on both sides. The other value is not lost: it goes into the case history as a conflict entry, with the field, both values and when each was made. Put it back by hand if the older value was the right one. Integriq's settings also list the latest conflicts.

## Migrating from GitHub to dossiq

You can use the sync as a way to move off GitHub issues for good.

1. Run the sync until every repository is in, and every user's issues and comments are checked in dossiq.
2. Compare counts: issues per repository on GitHub against cases per repository in dossiq. The fidelity report from the Jira migration ([Connecting to Jira](05-connect-jira.md)) works the same way and shows what to check.
3. Switch the sync off in **Issue sync**. The cases stay in dossiq. Uninstall the GitHub App on GitHub if nobody needs it any more.

Nothing is imported twice. Each case carries its issue's key (`github:owner/name#number`), so a second run finds the case and updates it.

## Considerations

- **Two-way.** GitHub syncs both ways. A change in dossiq lands on GitHub, which may be public. Jira, by contrast, only syncs into dossiq.
- **Webhooks need a public address.** GitHub tells integriq about a change at once, but only when it can reach your Nextcloud. Without a public address, integriq catches up every 15 minutes.
- **Rate limits.** GitHub limits how often an app may call it. Integriq waits when GitHub says so, so a large first run takes longer. It does not fail.
- **Users are matched by name and e-mail.** A comment from a GitHub user you did not link is filed under the sync's account, with the GitHub name in the note.
- **Attachments stay in Nextcloud.** Files on a case go to Nextcloud Files. They are never uploaded to GitHub.
- **Personal and client data.** Notes are internal unless you mark them public. Publishing a case always passes the content guard first.
- **Archived repositories** are read-only on GitHub. Changes made in dossiq cannot be written back to them.
- **What is not carried over.** Assignees and the milestone only go from GitHub to the case. Pull requests, project boards and GitHub Actions stay on GitHub.
- **Switching off and rolling back.** Switching the sync off stops all traffic and keeps every case. Switch it on again, and it picks up where it stopped.

## Next steps

- Read [Sync issues with GitHub](../../Features/github-issue-sync.md) for every field the sync writes.
- Connect Jira as well: [Connecting to Jira](05-connect-jira.md).
