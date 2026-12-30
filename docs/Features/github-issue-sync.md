# Sync issues with GitHub

An issue in a GitHub repository and a dossiq case can be the same piece of
work. With the issue sync you handle it in dossiq, and the people who work in
GitHub keep working there. Both sides stay in step.

The sync is part of integriq. Dossiq holds the cases; integriq talks to GitHub.

## What the sync does

### From GitHub to the case

- A new issue in a repository that syncs becomes a new case.
- A change to the issue (title, text, labels, open or closed, assignees,
  milestone) updates the case.
- A comment on the issue becomes a note on the case. It is filed under the
  Nextcloud user of the person who wrote it, when integriq knows who that is.
  Otherwise it is filed under the sync's account, with the GitHub name of the
  writer in the note.

GitHub tells integriq about a change straight away (a webhook). Every 15
minutes integriq also asks GitHub what changed, so a missed message is caught
up. The first time a repository syncs, its open issues are brought in as cases.

### From the case to GitHub

- A change to the case title, description, status or labels is written back to
  the issue. Closing the case can close the issue, when the administrator has
  linked that status to a closed issue.
- A case note marked **public** becomes a comment on the issue.
- A note is **internal** by default. An internal note stays in the case and
  never reaches GitHub, so what you write for colleagues does not end up in a
  repository that may be public.

Assignees, the milestone and comments only go from GitHub to the case, not
back.

## How a case is linked to an issue

The sync works with case type **Issue** from the package
**Issues van Conduction** (`conduction-issues`). An administrator installs it
once:

```bash
occ dossiq:package:install conduction-issues
```

Each case knows its issue through integriq's synchronisation contract for the
case, which holds the issue's key (for example
`github:example-org/example-repo#42`) and its link. The case page shows that
link in its Linked card. The case also shows these fields:

| Field | What it holds |
|---|---|
| `externeSleutel` | Deprecated: the key is on the contract now |
| `repository` | Deprecated: the repository is in the contract's key |
| `issueNummer` | Deprecated: the number is in the contract's key |
| `issueUrl` | Deprecated: the link is on the contract now |
| `trackerStatus` | `open` or `gesloten` (closed) |
| `labels` | The issue's labels |
| `toegewezen` | Who the issue is assigned to |
| `mijlpaal` | The issue's milestone |

The four deprecated fields stay on the case type, so a case written before the
move keeps its values until `occ integriq:contracts:adopt-external-refs` has
moved them onto the contract.

Which case type a new issue gets depends on its labels. The administrator links
labels to case types, for example `bug` to a case type for bugs, and chooses a
case type for issues without such a label.

## When both sides change the same thing

Sometimes a colleague changes the case title in dossiq while someone else
changes the issue title on GitHub. The rule is simple: **the later change
wins.** The sync compares when each change was made and keeps the newest one on
both sides.

The other value is not lost. It goes into the case history as a conflict
entry, with the field, both values and when each was made. You can look it up
there and put it back by hand if the older value was the right one.

The administrator also sees the latest conflicts in integriq's settings.

## Publishing a case to a repository

A case that starts in dossiq can also be published to GitHub as a new issue.
After that it syncs like any other issue. Select the cases on the **Cases**
page and choose **More → Publish to GitHub**. A content guard reads each case
first: a case with personal or client data, or a secret, waits for a reviewer
instead of going out. The steps are in the admin guide
[Connecting to GitHub](../user-guide/admin/04-connect-github.md#steps).

## Setting it up

An administrator sets up the sync in integriq. Dossiq needs no settings of its
own. The admin guide [Connecting to GitHub](../user-guide/admin/04-connect-github.md)
walks through it with screenshots, and adds how to migrate and what to weigh
first. In short:

1. **Create a GitHub App and connect it to integriq.** The sync signs in to
   GitHub as a GitHub App, never with a personal token. Every click in GitHub,
   the permissions the sync needs, the webhook address and secret, and the
   connection test are on integriq's page
   [Connect GitHub with a GitHub App](https://github.com/ConductionNL/integriq/blob/main/docs/features/github-app-connection.md).
2. **Configure the issue sync** in Nextcloud's admin settings, integriq, tab
   **Connections**, section **Issue sync**: which repositories sync, the label
   to case type links, which GitHub names belong to which Nextcloud users, and
   which case status closes an issue. Every setting is described on
   integriq's page
   [Issue tracker sync](https://github.com/ConductionNL/integriq/blob/main/docs/features/issue-tracker-sync.md).
3. **Start with a dry run.** Switch on **Dry run** first. The sync then only
   writes down what it would do, in the Nextcloud log, and changes nothing in
   dossiq or on GitHub. When that looks right, switch it off.
