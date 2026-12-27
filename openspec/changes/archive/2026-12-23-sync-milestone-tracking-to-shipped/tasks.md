## 1. Spec

- [x] 1.1 Replace the enforceable-dependency requirement with the timeline-ordering one
- [x] 1.2 Correct the deadline calculation example to a Monday start and the calculator's date

## 2. Tests

- [x] 2.1 `MilestoneScheduleTest::testFiveWorkingDaysFromAMondaySkipTheWeekend` (literal dates)
- [x] 2.2 `MilestoneServiceProgressTest::testMarkDoesNotWaitForAPredecessor`
- [x] 2.3 Link the sequential and parallel scenarios to the existing schedule tests

## 3. Sync

- [x] 3.1 Merge the delta into `openspec/specs/milestone-tracking/spec.md` and archive this change
