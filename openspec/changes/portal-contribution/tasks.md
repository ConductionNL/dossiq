# Tasks: portal-contribution

- [x] **T1**: Add `OCA\Dossiq\Portal\PortalContributionProvider` — a
  dependency-free class (`getAudience` + `getContribution`) declaring the supplier
  audience's collections (supplierTender/Contract/Invoice) + inbox
  (supplierMessage), scoped by `supplierRef`. Discovered by Portaliq via
  convention FQCN, duck-typed. LIVE-VERIFIED: a supplier logging into the Portaliq
  portal sees dossiq's tenders/contracts/invoices scoped to their `supplierRef`.

- [x] **T2**: Retire dossiq's in-app supplier views (`src/views/leverancier/*`,
  `manifest.d/60-leverancier.json`) once Portaliq renders the contribution; keep
  the API + facades. DONE by `move-portals-to-portaliq` T3-T5 (views, registry
  entries and manifest fragment deleted; the API and facades stay).

- [x] **T3**: Wire `x-openregister-notifications` on `supplierMessage` (and the
  contractExpiring / invoiceDue / tenderPublished rules) to email the supplier via
  OpenRegister's notification engine (email channel + `field` recipient kind).
  Built on the `email` recipient kind (OpenRegister REQ-ERO-007), which reads an
  address through a reference: `{kind: email, field: supplierRef.contactEmail}`
  (a `field` entry takes a Nextcloud uid, and a supplier has none). The supplier
  schema gains `contactEmail` (1.2.0). Rules: `supplierMessageReceived` (created,
  outbound only), `tenderPublished` (status changed), `contractExpiring` (daily,
  end date within 90 days), `invoiceDue` (daily, due within 7 days, not paid or
  rejected). Pinned by `SupplierPortalNotificationsTest`; all four pass
  OpenRegister's `NotificationAnnotationValidator`. Delivery itself is
  OpenRegister's (covered by its `ReferencedAddressNotifierTest`).
