# Design

Remove the five objects, nothing else. No code changes: `case-approval-route` already answers `routed: false` for a
case without stages (spec scenario "No decidiq or no route"). The route template keeps the board's five steps so the
stages can come back by re-adding the objects once decidiq keeps them on the demo build.
