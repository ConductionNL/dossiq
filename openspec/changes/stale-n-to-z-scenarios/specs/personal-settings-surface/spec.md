## MODIFIED Requirements

### Requirement: The coordinator substitution console stays an app page

#### Scenario: The admin console is unaffected

- **GIVEN** the manifest
- **THEN** the app declares no `/substitution-admin` page and no menu entry for it, and a bookmark to `/substitution-admin` sends the browser to the Substitution tab of the admin settings (Ruben, 20 October 2026)
- **AND** a non-coordinator calling its endpoints is refused server-side
