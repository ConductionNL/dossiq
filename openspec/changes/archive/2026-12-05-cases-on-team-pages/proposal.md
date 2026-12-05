# A case shows on its team's page

## Why
OpenRegister's team resource provider is on main (openregister platform-team-resource-provider, handed over by
or-03 on 5 Dec 2026 as 3.1): a schema opts its objects onto Nextcloud team pages by naming the property that holds
the owning team, and the default is out. Dossiq's cases already name their handling team in `assignedGroup`.

## What changes
- The `case` schema declares `x-openregister-team-resources: { teamProperty: assignedGroup }`, in the register
  fragment `lib/Settings/register.d/99-case-team-resources.json` (ADR-037), which moves the case schema to 1.79.0 so
  existing instances re-import the configuration.
- Dossiq registers no provider; no other schema opts in.

## Out of scope
Nextcloud's Teams app asks the provider with a team (circle) id, while `assignedGroup` holds a Nextcloud group id.
Matching a team to the groups that are its members is the provider's job in OpenRegister, not a second property here
(design D-1 there: no membership model of its own).
