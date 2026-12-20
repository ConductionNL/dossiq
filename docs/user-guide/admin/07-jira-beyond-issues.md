---
sidebar_position: 7
title: "Jira to dossiq: dashboards, filters, boards, automation and permissions"
description: "What happens to everything in Jira that is not an issue: dashboards and gadgets, saved filters and JQL, boards, sprints and plans, automation rules, permission and notification schemes, users and groups, and installed apps."
---

# Jira to dossiq: dashboards, filters, boards, automation and permissions

Issues are only half of a Jira site. The other half is the way people look at them: dashboards, saved filters, boards, plans, automation rules and permissions. This page says where each of those goes when you move to Nextcloud, what you port as configuration, and what you deliberately leave behind.

How issues themselves map (issue types, workflows, fields, tags, sub-tasks, links, attachments, history) is on the page *Jira to dossiq: what maps to what*. How to connect the sync is on [Connecting to Jira](./05-connect-jira.md).

## The rule of thumb

- **Issues are mirrored.** During the parallel run the sync keeps cases in step with Jira, one way.
- **Configuration is ported once.** Dashboards, views, boards and flows are set up in Nextcloud one time, after you freeze configuration changes in Jira. They are not synced live.
- **Every app owns its own part.** Dossiq holds cases, planninq projects, boards, sprints and roadmaps, launchpad the dashboards, and OpenRegister the saved views, flows, permissions and notifications.

Start with an inventory. For each item, look at whether anyone still uses it (favourites, shared with a team, last sprint, enabled rule). Port what is alive, archive the rest.

## What goes where

| In Jira | In Nextcloud | Notes |
|---|---|---|
| Dashboard | Launchpad dashboard | One launchpad dashboard per Jira dashboard you keep. Personal dashboards are rebuilt by their owners. |
| Gadget: filter results, issue list | Launchpad list widget on a saved view | Port the filter first, then bind the widget to it. |
| Gadget: pie chart, statistics, two-dimensional | Chart widget on an OpenRegister aggregation | Group by status, handler, type or a tag. |
| Gadget: activity stream | Nextcloud Activity widget | Built in. |
| Gadget: sprint burndown, sprint health | Planninq sprint widget | Check that your planninq version has it. |
| Gadget: Tempo hours, budget burn-up | Humaniq and shillinq widgets | Hours live in humaniq, budgets in shillinq. |
| Saved filter (JQL) | OpenRegister saved view | Owner and sharing carry over: a shared filter becomes a public view. |
| Kanban board | Saved view with the kanban presentation | Columns follow the case status; dragging a card runs the status transition and its checks. |
| Scrum board, sprint | Planninq board and sprint | Closed sprints stay on the case as history. |
| Plan (Advanced Roadmaps) | Planninq roadmap | Plans that span several projects are the ones worth keeping. |
| Automation rule | OpenRegister flow, or a calculated field | See [Automation](#automation). |
| Permission scheme | OpenRegister register permissions and case access | Project roles become Nextcloud groups. |
| Notification scheme | OpenRegister notification rules | The default scheme needs no work. |
| Issue security level | Case confidentiality | Only where a level is actually set on issues. |
| Screen, field configuration | Case type form | Part of the case type; see the issue mapping page. |
| Users and groups | Nextcloud users and groups | Matched by e-mail address. |
| Priority, resolution, link type | Case priority, case result, relation type | |

## Filters and JQL

Most JQL translates directly to an OpenRegister search:

| JQL | Saved view |
|---|---|
| `status = "In Progress"` | filter `status` equals |
| `priority in (High, Highest)` / `not in` | filter with several values / excluded values |
| `assignee is EMPTY` / `is not EMPTY` | empty / not empty filter |
| `text ~ "invoice"` | search term |
| `ORDER BY priority DESC, created ASC` | sort on several fields |
| `project = ABC` | filter on the case's project |
| a checkbox custom field, such as a flag | a tag on the case |

Three things do not translate one to one yet:

- **`OR` between different fields.** A view combines its filters with AND. Split such a filter into two views, or put the shared meaning in a tag.
- **`openSprints()`.** Filter on the sprint of the case instead, and update the view when a new sprint starts, or use the planninq board for the running sprint.
- **Relative dates** such as `startOfYear()` and `now()` in a list. Aggregation widgets accept relative dates; a list view does not yet.

Port the filters people use: the favourited ones, those shared with a team, and those a board or a dashboard depends on. Keep the JQL of the rest in your archive.

## Automation

Jira automation rules have three typical shapes, and each has its own home.

| Jira rule shape | Example | In Nextcloud |
|---|---|---|
| Calculate a field from other fields | risk score = likelihood × impact; weighted value = amount × chance per stage | A calculated property on the schema. No flow needed. |
| On a schedule, find issues and change them | every night, mark sent invoices past their due date as overdue | A scheduled OpenRegister flow. |
| On create or change, add follow-up work | a new onboarding request creates seven checklist tasks; an incident creates an evaluation task | A case type with a task template, or a flow on the case event. |

Rules that post to Slack become a Nextcloud notification or a message in a Talk conversation. Disabled rules, and rules on archived projects, are not ported.

## Permissions, notifications and security

Jira's simplified per-project schemes give each project its own roles. In Nextcloud you express the same thing with groups:

1. Create a Nextcloud group per role that matters (for example *Developers*, *Back office*, *Quality*).
2. Give each group read or write access on the register in OpenRegister.
3. For cases that only some people may see, set the case confidentiality, and add the people as case roles.

Notification schemes that were never changed from the default need no work: OpenRegister notifies the handler and the followers of a case. An issue security scheme only matters if issues actually carry a security level; check that before you port it.

## Users and groups

Users are matched by e-mail address. Jira's API often hides e-mail addresses, so expect to match some active users by hand once. People who left keep their name on the history of a case, but do not get a Nextcloud account. App and bot accounts are not carried over, nor are Atlassian's own product groups.

## Apps and webhooks

Look at every installed app and every webhook under *System → WebHooks* in Jira:

- **Webhooks to other tools** stop with Jira. If a tool still needs the events, connect it to Nextcloud through integriq instead.
- **Webhooks that are disabled** can simply be dropped.
- **Apps that only change the Jira screen** (toolkits, home pages) have nothing to carry.
- **Apps that hold data** (time tracking, assets, forms) need their own migration. Tempo is covered on [Connecting to Jira](./05-connect-jira.md).

## The order that works

1. Take the inventory and decide, per item, port or archive.
2. Freeze configuration changes in Jira.
3. Create groups and users, then port views, boards, dashboards and flows, once.
4. Keep the issue sync running through the parallel run.
5. Run a last reconcile, set Jira to read-only, export your archive, and switch Jira off.
