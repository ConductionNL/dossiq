# A case can be shared through Nextcloud's own sharing

## Why
OpenRegister's platform share routing is on main (openregister platform-share-provider, handed over by or-08 on
5 Dec 2026 as 3.1): a share made through Nextcloud's sharing surface on an object's folder becomes an ordinary object
grant, but only when the object's schema declares `configuration.platformSharing: true`; the default is out.

## What changes
- The `case` schema declares `platformSharing: true`, in the register fragment
  `lib/Settings/register.d/99-case-platform-sharing.json` (ADR-037), which moves the case schema to 1.80.0 so existing
  instances re-import the configuration.
- Dossiq builds no sharing surface; no other schema opts in.
