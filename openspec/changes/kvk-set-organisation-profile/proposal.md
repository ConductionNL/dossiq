# The KvK example set fills the organisation register facts

## Why

`kvkCompany` carries the `registered-organisation` profile (change `organisation-register-profile-adoption`) and the
organisation page shows officers, beneficial owners, establishments and activities. The KvK cast now holds that data
(openregister `kvk-cast-organisation-profile`), but the dossiq set copied only the name, number, form and address.

## What changes

Each of the eight `kvkCompany` rows in `lib/Settings/example-sets/kvk.json` copies the profile fields the cast fills,
each as one whole `{{cast:<key>.<field>}}` placeholder. A field the cast leaves empty is not written, since an empty
cast value is a gap and a gap refuses the set. Data only; no code.
