# Tasks: setup-status-non-admin-preload

- [x] 1.1 Preload `setup_status: {forbidden: true}` for a non-admin on dossiq's own page
  - Files: lib/Listener/SetupStatusInitialStateListener.php (on `BeforeTemplateRenderedEvent`, beside the other
    first-load initial states), registered in lib/Listener/Registrar/OnboardingListenerRegistrar.php
  - Test: tests/Unit/Listener/SetupStatusInitialStateListenerTest.php, tests/Unit/AppInfo/OnboardingListenerRegistrarTest.php
  - Not in `DashboardController`: `BespokeServiceRegistrar` builds that controller by hand, so new optional
    constructor arguments are never passed, and the controller sits at phpmd's coupling limit (13).
