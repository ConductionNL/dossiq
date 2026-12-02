# Design

## Why a separate schema, not an optional KVK number
`kvkCompany` mirrors the KvK register (identity `kvkNumber`, owned fields synced from KvK). Making the number optional
would let a row look registered while no registry backs it. A separate set says what it is: an organisation nobody
looks up in a Dutch registry. It carries no `x-openregister-registry` block, so nothing syncs or overwrites it.

## Projection
Initiator type `company` keeps the case list, its filter and the requester column working unchanged; the source id is
empty because there is no registry number to show.

## Order
`PARTY_SCHEMAS` and the projection ask the registry sets first and the new set last, so an existing install reads
exactly what it read before when no such row exists.
