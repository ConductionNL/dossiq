# Design

`IL10N` is an optional third constructor argument (`?IL10N $l10n = null`); without it the service keeps its English
text, so existing construction in tests and elsewhere is unchanged. Nextcloud's DI injects the app's `IL10N`.

The marker stores the reason as text (unchanged shape). Translating at write time keeps the frontend generic: the
attention-flag widget prints `reason` as it is. The language is the saving user's; system writes (example sets, the
background job) use the instance default, which is what a demo needs.

The advice count uses `n('%n advice request is past the date it was asked for.', '%n advice requests are past the date they were asked for.')`
instead of the `(s)` spelling.
