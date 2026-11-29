# Tasks: a-finished-objection-releases-its-hold

- [x] 1.1 `BezwaarLegalHoldListener` releases the case's hold when an `objectionProceeding` is created or updated with a final status (Handled, Inadmissible, Withdrawn); other updates change nothing (test `BezwaarLegalHoldApplyTest::testAFinalStatusReleasesTheHoldAndARunningUpdateChangesNothing`).
- [x] 1.2 `BezwaarSubscriptionRegistrar` subscribes the listener to `ObjectUpdatedEvent` as well (test `BezwaarSubscriptionRegistrarTest`).
- [x] 2.1 Spec: the "Legal proceedings MUST suspend archival via OR legal holds" requirement gains the final-status scenario.
