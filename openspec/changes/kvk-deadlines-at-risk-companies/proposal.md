# The kvk cases at risk name their company and KVK number, as the board

## Why
Board kvk/LpTeamLead "Termijnen in gevaar" lists six cases with an Onderneming and a KVK-nummer column (90918342,
90655019, 90412736, 90266480, 90733105, 90655019); launchpad's teamleider list reads them from the case's projected
`initiatorDisplayName` and `initiatorSourceId`. Two of the six, HR-2026-0412 (Bakkerij De Gouden Korst) and
HR-2026-0380 (Stichting Buurtkracht Oost), named a person as requester, so the columns showed Fenna Roelofs and Joris
Meulenbelt and a BSN instead of the company and its KVK number (coordinator FIXES 2 Dec, KD3 NOTE KH 10:28).

## What changes
`lib/Settings/example-sets/kvk.json` only:
- HR-2026-0412 and HR-2026-0380 take the company (`bedrijf-goudenkorst`, `bedrijf-buurtkracht`) as requester, as
  every other company case of the set does; the person stays on the case as a role (Fenna: Ondernemer, already
  there; Joris: a new Bestuurder role on HR-2026-0380).
- Every company-requested case writes `initiatorSourceId` = the company's KVK number, the value RequesterProjection
  derives on save, so the field is filled even where the projection does not run and the set's proof keeps it.
