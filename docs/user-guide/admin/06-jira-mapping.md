---
sidebar_position: 6
title: "Jira to dossiq: what maps to what"
description: "How Jira issue types, workflows, statuses, fields, labels, sub-tasks, links, attachments and history map onto dossiq case types, flows and case data, and what is deliberately not carried."
---

# Jira to dossiq: what maps to what

When you move off Jira, every piece of Jira data needs a home in its native form, not as a blob of text on the case. This page lists, for each kind of Jira data, where it lands in dossiq (or in a neighbouring app) and what you configure for it. The examples are generic: map your own Jira site the same way.

Two rules hold throughout:

- **Procedures are configuration.** A Jira workflow becomes the statuses of a case type plus a flow, written in a case type package. No Jira workflow becomes code. See [Configure case types and workflows](./01-configure-case-types.md).
- **Nothing is dropped silently.** Every Jira field is either carried, carried in a reduced form with a stated reason, or listed as not carried.

## Issue types → case types

Start by counting how many issues each Jira issue type holds, per project. Then decide per issue type:

| Jira issue type | Usual target | Why |
|---|---|---|
| Task, Story, Bug | One case type (for example *Issue*) with a `type` property (task / wish / bug) | They share one workflow. Separate case types add nothing. |
| Epic | Its own case type | Its own statuses (no review or deploy steps) and it is the parent of other cases. |
| Sub-task | A **task** on the parent case; a **sub-case** only when the sub-task carries time, comments or attachments | A dossiq task is a to-do with an owner and a due date; a sub-case has notes, files and hours of its own. |
| Service desk types (incident, question, change) | One service-desk case type with a `type` property | They follow one service workflow with customer-waiting statuses. |
| Decision-like types | A decision case type, or an existing decision package | Decisions must stay findable as decisions. |
| Types used for sales, invoices or budgets | Not dossiq: the CRM app (leads) or the finance app (invoices, budgets) | Those apps hold that data natively. |
| Types that only exist to book time on | The general case type with a tag | Keeps every worklog's issue key resolvable; the hours themselves land in the time registration app. |

Rule of thumb: give an issue type its own case type when its **workflow** or its **fields** differ. Merge it into another case type, with a `type` property, when only the name differs.

## Workflows → statuses and flows

### Statuses

Jira groups every status in a category (*To do*, *In progress*, *Done*). Map each status in use to a case-type status:

| Jira status | dossiq |
|---|---|
| To Do, Backlog, Open | The initial status (*New*) |
| Selected for Development, Ready for Sprint | One *picked up* status. The sprint itself is a case property, not a status. |
| In Progress | *In progress* |
| Review | *In review* |
| Refinement, Ready to deploy, Waiting for customer | A status of their own when the team really works in them |
| On hold | Not a status: **suspend** the case with a pause reason |
| Done, Closed, Resolved | The final status; the Jira **resolution** becomes the case **result** |
| Rejected, Won't do | The final status with a result such as *No action needed* |

### Transitions and their rules

A Jira transition carries conditions, validators and post-functions. Most of them are things every dossiq transition already does.

| Jira rule | dossiq |
|---|---|
| Fire event, reindex, update status, add comment, write change history | Built in: every status move writes the audit trail and fires its event |
| Permission condition (for example *Resolve issues*) | `roleGuard` on the transition |
| Field required validator | `requiredField` guard on the mapped case property |
| Value field condition (a field must have a value) | `requiredField` guard |
| Update field post-function that sets or clears the resolution | The case result, set when the case closes and removed when it reopens |
| Create permission validator | Who may create cases of the type (its roles) |
| Assign to current user | Not available as an automatic action yet |
| Global transition (from any status) | One explicit move per source status in the case type package. A wildcard source is refused when a case type is published, so every move the flow allows is drawn and checked |

When a Jira project uses **two workflows for two issue types** (one for epics, one for tasks), that is a sign the issue types belong in two case types: a dossiq case type has one flow.

## Fields

### System fields

| Jira field | dossiq |
|---|---|
| Summary, description | Case title and description (Jira rich text is converted to Markdown) |
| Created, resolved, due date | Start date, end date, planned end date |
| Reporter, assignee | Reporter and handler of the case |
| Priority | The case priority (for example Highest → critical, High → high, Medium → normal, Low and Lowest → low) |
| Status, resolution | Case status and case result |
| Labels, components | Tags on the case |
| Parent, epic link | The parent case |
| Issue links | Case relations |
| Comments | Notes on the case, with the original author and date |
| Attachments | Files in the case's Nextcloud folder |
| Change history | Audit trail entries with the original author and timestamp |
| Worklogs, time spent | Hours in the time registration app, linked to the case |
| Watchers | Followers of the case |
| Sprint | A case property (the last sprint); earlier sprints stay in the history |

### Custom fields

Map each custom field by its type, after checking how many issues actually carry a value. Many custom fields turn out to be empty everywhere: list them and carry nothing.

| Jira custom field type | dossiq |
|---|---|
| Text, text area | A string property on the case type (Markdown for long text) |
| Number (story points, estimate) | A number property |
| Date, date-time | A date property |
| Single select | An enum property with the same options, or a tag when the field is used as a label |
| Multi-checkbox, multi-select | Tags (one tag per checked option), or an array property |
| User picker | A role on the case |
| Issue picker | A case relation |
| Board-only fields (rank, colour, flag) | Not carried; a flag can become a tag |
| Fields an app computes (time in status, first response date) | Not carried as fields; they can be recomputed from the audit trail |

### Entity properties

Jira apps can store hidden key/value data on issues and projects (entity properties). Sample a few issues per app before you switch off: most of it is app bookkeeping that can go, but check before you decide.

## What is deliberately not carried

- **Boards, filters and dashboards.** Dossiq has its own lists, saved views and dashboards; rebuild the ones people still use. How each one ports is on [Jira to dossiq: dashboards, filters, boards, automation and permissions](./07-jira-beyond-issues.md).
- **Board order (rank) and issue colours.** Display settings of a Jira board.
- **The development panel.** Repository and pull request links live on the case itself.
- **Votes**, when nobody used them.

## Related

- [Configure case types and workflows](./01-configure-case-types.md)
- [Automatic actions](./02-automatic-actions.md)
- [Jira to dossiq: dashboards, filters, boards, automation and permissions](./07-jira-beyond-issues.md)
