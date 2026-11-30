# Proposal: user-preferences-initial-state

## Why

Every dossiq page reads each user preference with its own
`GET /api/preferences/{key}` (Cases: five of them). Each is a full Nextcloud
request of ~40 ms bootstrap for ~1 ms of work, in the boot burst where the
page's list read waits for a PHP worker. nextcloud-vue (#2556) answers the
first read of each key from a `user_preferences` initial state when the page
carries one.

## What

Dossiq's own logged-in page carries `user_preferences`: every preference the
reader set through PreferencesController, keyed as the route names it.
