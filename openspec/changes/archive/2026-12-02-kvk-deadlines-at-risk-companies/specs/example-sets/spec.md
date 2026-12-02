## ADDED Requirements

### Requirement: The kvk cases at risk name their company and KVK number
Every case of the kvk example set that falls in "Termijnen in gevaar" (open, deadline within seven days) MUST have a
kvkCompany row as requester, `initiatorType` company, `initiatorDisplayName` the company's trade name and
`initiatorSourceId` its KVK number.

#### Scenario: the teamleider reads the cases at risk
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens Mijn team
- THEN "Termijnen in gevaar" shows for HR-2026-0412 Bakkerij De Gouden Korst, 90412736
- AND for HR-2026-0380 Stichting Buurtkracht Oost, 90266480
