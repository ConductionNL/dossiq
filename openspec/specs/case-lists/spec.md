# case-lists Specification

## Purpose
What dossiq does for case lists. The requirements were first written by the change `saved-views-default-views` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-saved-views-default-views/`) and cover: The case lists ship default views.

## Requirements

### Requirement: The case lists ship default views

The Cases page SHALL declare the default views "Mine, overdue", "Mine, due
this week" and "Unclaimed, overdue", each the literal union of the quick-filter
chips it combines. The Queue page SHALL declare "Late" and "This week", each the
deadline window of the matching chip. Every name SHALL have a Dutch translation.

#### Scenario: a default is two chips combined
@e2e exclude covered by tests/Unit/Settings/CombinedDefaultViewTest.php::testMineOverdueIsTheMineAndOverdueChipsMerged (phpunit)

- **GIVEN** the Cases manifest
- **WHEN** the `mine-overdue` default is read
- **THEN** its filters equal the Mine chip's filter merged with the Overdue chip's filter

#### Scenario: Dutch names
@e2e exclude covered by tests/vitest/defaultSavedViews.spec.js ('names the three late and this-week views in Dutch, under the library\'s Default views heading') (vitest)

- **GIVEN** the Dutch locale
- **WHEN** the saved-views menu opens on Cases
- **THEN** it lists "Mijn zaken, te laat", "Mijn zaken, deze week" and "Niet toegewezen, te laat" under Standaardweergaven

### Requirement: Lists that were pages open as views of Cases

The old addresses of Assigned to me, the team queue and the data subject
requests SHALL redirect to the Cases page with that view applied, and the
views SHALL filter as the pages did.

#### Scenario: A bookmark of Assigned to me
@e2e exclude covered by tests/vitest/retiredListAddressesKeepTheirQuery.spec.js ('/my-work still opens default:my-work with nothing else asked') and tests/vitest/defaultSavedViews.spec.js ('opens Assigned to me on the urgency order, which the Cases sort offers from the work queue') (vitest)
- GIVEN a bookmark of /my-work
- WHEN it is opened
- THEN the browser lands on `/cases?savedView=default:my-work`
- AND the Cases page lists the open cases assigned to the reader, as the page did

#### Scenario: A bookmark of the data subject requests
@e2e exclude covered by tests/vitest/retiredListAddressesKeepTheirQuery.spec.js ('/privacy/requests still opens default:data-subject-requests with nothing else asked') and tests/vitest/defaultSavedViews.spec.js ('keeps the data subject requests on the request kind') (vitest)
- GIVEN a bookmark of /privacy/requests
- WHEN it is opened
- THEN the browser lands on `/cases?savedView=default:data-subject-requests`

### Requirement: A view keeps what its page had

Each view that replaced a page SHALL carry that page's presentation as page
config overrides, so nothing a user had on the page is lost.

#### Scenario: The team queue view
@e2e exclude partly covered by tests/vitest/caseListViewsKeepWhatPagesHad.spec.js (vitest: the three counts, the chip per case type, the Team today panel with the per-type cards, and the Waiting column); the count badge on the menu entry needs a rendered menu and is not asserted
- GIVEN the Cases page with the `team-queue` view applied
- THEN it shows the three counts, a chip per case type, the Team today and per-type cards and the Waiting column, and its menu entry carries the count badge

#### Scenario: A bookmark of the team queue
@e2e exclude covered by tests/vitest/retiredListAddressesKeepTheirQuery.spec.js ('/queue still opens default:team-queue with nothing else asked') and tests/vitest/defaultSavedViews.spec.js ('keeps the team queue equal to the Unclaimed chip on the reader\'s team, with its late and this-week windows') (vitest)
- GIVEN a bookmark of /queue
- WHEN it is opened
- THEN the Cases page opens with the `team-queue` view, every open case nobody picked up

#### Scenario: Complaints on an instance with the complaint case type
@e2e exclude covered by tests/Unit/Controller/ManifestControllerTest.php::testManifestAddsTheComplaintsViewWhenTheInstanceHasThatCaseType (an instance with the case type identified klacht-behandeling gets the complaints view ahead of the pinned ones) (phpunit)
- GIVEN an instance with a case type identified `klacht-behandeling`
- WHEN the app loads its manifest
- THEN the Cases page has a Complaints view filtering on that case type

### Requirement: The menu entries of the retired pages keep their ids

The team queue and Assigned to me SHALL keep their menu entries `Queue` and
`MyWork`, each opening its view of the Cases page, so a user's pins of them
keep working and the default pins are unchanged.

#### Scenario: A user pinned Assigned to me
@e2e exclude covered by tests/vitest/navDedupAndGrouping.spec.js ('has no child labelled My work, and names its two case lists apart') (vitest)
- GIVEN a user whose pins are `MyWork` and `Tasks`
- WHEN they open the menu
- THEN the pinned Assigned to me entry opens `/cases?savedView=default:my-work`

### Requirement: No case-type-specific pages or menu entries

Dossiq SHALL have no list page or menu entry per case type (Ruben, 20 October
2026). A list of one case type SHALL be a default view of the Cases page
(`woo-requests`, `complaints`, `data-subject-requests`, `subsidies`), and a
user who wants another makes a view. Pages over a case type's own records
SHALL be reached from settings or administration, never from the main menu.

#### Scenario: A bookmark of the subsidies list
@e2e exclude covered by tests/vitest/retiredListAddressesKeepTheirQuery.spec.js ('/subsidies still opens default:subsidies with nothing else asked') and tests/vitest/caseListViewsKeepWhatPagesHad.spec.js ('filters on one case type and hides drafts and hidden statuses') (vitest)
- GIVEN a bookmark of /subsidies
- WHEN it is opened
- THEN the Cases page opens with the `subsidies` view, the cases of the subsidie case type

#### Scenario: A data subject request is filed from its view
- GIVEN the Cases page with the `data-subject-requests` view applied
- WHEN the reader chooses New data subject request
- THEN the create form asks for the request kind (`dataSubjectRequestType`)
