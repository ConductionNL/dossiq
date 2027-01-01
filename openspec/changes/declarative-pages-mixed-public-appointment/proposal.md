# The public appointment page is manifest config

## Why
`PublicAppointment` (`/public/appointments/:id`) was a hand-written `type: "custom"` page because the library had no public page. nextcloud-vue now has `public: true` on a page and a detail page over an app endpoint (nextcloud-vue#3765, #3766, #3770).

## What changes
- `PublicAppointment` is a public `type: "detail"` page: it reads the token endpoint, shows the date with its time and the status, and offers Cancel only while the appointment is scheduled.
- `PublicAppointmentPage` and its spec are deleted; the recorded custom-page exceptions drop to four.
- `@conduction/nextcloud-vue` goes to 2.313.0-dev.66, the first build checked whose schema accepts `public` on a page; the vendored schema copy follows.

## Out of scope
Picking a new slot on the public page: the old page never offered it.
