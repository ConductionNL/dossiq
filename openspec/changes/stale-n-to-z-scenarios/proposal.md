# Proposal: stale-n-to-z-scenarios

Two scenarios described a component and a page that have since been retired, so no test could prove them.

- `template-library`, "the picker has one home, and it is reachable": `TemplatePicker` no longer exists. The result template is a template input on the close form a handler reaches (`CaseLifecycleMenuDialog`), proven by `tests/vitest/lifecycleMenuResultTemplate.spec.js`.
- `personal-settings-surface`, "The admin console is unaffected": the `/substitution-admin` page is gone and its address redirects to the Substitution tab of the admin settings (Ruben, 20 October 2026), proven by `tests/vitest/substitutionAdminAddress.spec.js` and the refusal tests in `tests/Unit/Controller/SubstitutionControllerContractTest.php`.

No code changes. Story: ConductionNL/dossiq#10796.
