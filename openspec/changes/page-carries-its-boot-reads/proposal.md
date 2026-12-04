# Proposal: page-carries-its-boot-reads

## Why

Every dossiq page's shell sends the same GETs at boot, before the page's own
data: the per-user manifest (`/api/manifest`), the settings, the reader's
teams (`/api/me/team`), the saved-view menu preference and, for an
administrator, the setup status. They go out in the boot burst beside the
page's OpenRegister reads; each answers in 20-60 ms alone but 100-170 ms in
the burst, and each pays Nextcloud's per-request bootstrap on the same few
PHP workers as the page's data. Measured on the sandbox reference stack
(PERF-HANDOFF, perf-K1 4 Dec 2026): 18-23 requests per budget page, totals
+230..+460 ms over the core Dashboard (rule: +150).

## What

`PageBootReads` answers those reads in-process, for the signed-in user,
through the same controller actions while `DashboardController` renders the
SPA page, and provides them as initial state: `boot_reads` (a list of
`{path, data}`) and, for an administrator only, nextcloud-vue's
`setup_status` (which `useSetupStatus` already reads). A read that does not
answer 200 or fails is left out, so the browser asks it as before.
`src/services/bootReads.js` installs an axios request interceptor in
`main.js` before the app mounts: the first GET of each carried path is
answered from the page (one task later, so the answers land after the boot
task and do not hold the first paint); any later GET goes to the network.
The interceptor removes itself once every carried read was served.

Same pattern as launchpad's `WorkspaceApiReads` / `carriedApiReads`.
