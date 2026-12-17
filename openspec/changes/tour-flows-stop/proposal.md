# tour-flows-stop

## Why

Hydra gate 70 (walkthrough-flows-stop) fails an app that ships a `type:"flows"` page which its getting-started tour
never points at. b7da33f6 (17 Dec 2026) gave the tour that stop: `see-flows`, after Case types, under Advanced. Flows is
set up by the administrator and may be hidden from a person, so the stop is optional and can be skipped with Next. The
requirement "The tour has the six steps of board DqTour" still said six steps with no Next button, and the two tests
that read it (`tourTellsTheTruth.spec.js`, `walkthroughStepTitles.spec.js`) went red on main.

## What changes

- The tour keeps board DqTour's six steps and adds one optional Flows stop before the last step. Only that stop offers a
  Next button; every required step still moves on only when the person opens the page.
- The Dutch title of the stop is "Flows", the same word as the Dutch menu label.

## Impact

`src/manifest.json` already carries the stop. Only the two tests and this requirement change.
