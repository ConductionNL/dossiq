# The page carries the reader's preferences

## Why

Every dossiq page boot asks `GET /api/preferences/{key}` for the saved-view menu
(`cn_saved_view_menu`), and an index page also for its column layout
(`columns.<list>`) and manual order (`cn_manual_order_<list>`). The answers are a
few bytes, but the requests join the boot burst of ~12 parallel requests on the
shared php-fpm workers, and the list read waits for them.

nextcloud-vue already answers these reads from the page when it carries
`user_preferences` (`{values: {<lookup key>: <value>}}`, its
user-preferences spec), and OpenRegister carries them. dossiq did not.

Upper bound on the sandbox reference stack (nginx answering these three reads
and `me/team` at once; 3 interleaved rounds x 5 warm loads): Cases total
1345 -> 1236 ms, first useful content 1102 -> 1041 ms.

## What changes

- `CarriedUserPreferences` builds `user_preferences`, which `WalkthroughSeenInitialStateListener` provides lazily on
  dossiq's own logged-in page: every stored `pref_*` user value, keyed as the
  library looks it up (lower-cased, only `[a-z0-9-]`, at most 64 characters).
- When two stored keys reduce to the same lookup key, or the values exceed
  64 KB, nothing is carried and every read asks the endpoint as before.
