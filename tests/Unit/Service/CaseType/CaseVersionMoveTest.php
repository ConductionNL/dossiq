<?php

/**
 * Unit tests for CaseVersionMove: what a move costs, and when it is refused.
 *
 * 🔴 WHAT THESE GUARD IS A CASE LANDING SOMEWHERE NOBODY CHOSE. A statusType
 * carries no identity that survives a version: the copy writes each row as a
 * new object with a new uuid, so the only thing two versions of one status
 * share is what it is called. The mapping is therefore by name, and a version
 * where the author renamed or deleted the status a case sits in is precisely
 * the case that cannot be mapped. Guessing a landing status there, the target's
 * first one say, would be a write nobody can read back afterwards, so the test
 * that matters most is the refusal, and that it NAMES the status.
 *
 * The second thing they guard is what the preview promises. A handler about to
 * move a case is shown which fields the other version drops, and the answer
 * that matters is which of those this case has actually FILLED IN. A preview
 * that listed every dropped field equally would bury the two answers about to
 * be lost in a list of twenty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Cases\CaseAnswerReader;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionChain;
use OCA\Dossiq\Service\CaseType\CaseVersionDiff;
use OCA\Dossiq\Service\CaseType\CaseVersionMove;
use OCA\Dossiq\Service\CaseType\DerivedCaseTypePayload;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\TranslatedText;
use OCA\Dossiq\Tests\Unit\Service\Cases\BuildsRebindConverter;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for CaseVersionMove.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseType\CaseVersionMove::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeVersionChain::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseVersionDiff::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\DerivedCaseTypePayload::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseAnswerReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\RebindValueConverter::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\StatusPublicLabels::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\RowOrigins::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\WorkflowTemplateBinding::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseMergeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\VersionMoveAct::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRecordAccess::class)]
class CaseVersionMoveTest extends TestCase {

	use BuildsRebindConverter;

	/**
	 * The store every test reads and writes, keyed by id.
	 *
	 * @var array<string, array{__schema: string, data: array<string, mixed>}>
	 */
	private array $store = [];

	/**
	 * The writes the object service recorded.
	 *
	 * @var array<int, array{schema: string, id: string, object: array<string, mixed>}>
	 */
	private array $writes = [];

	/**
	 * Two published versions of one case type, and a case running on version 1.
	 *
	 * Version 2 renames nothing by default, so the happy path maps. Each test
	 * that wants a hole in the mapping makes it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = [
			'ct-1' => ['__schema' => 'caseType', 'data' => [
				'id' => 'ct-1',
				'title' => 'Bezwaar',
				'identifier' => 'CT-1000',
				'isDraft' => false,
				'version' => 1,
				'supersededBy' => 'ct-2',
			]],
			'ct-2' => ['__schema' => 'caseType', 'data' => [
				'id' => 'ct-2',
				'title' => 'Bezwaar',
				'identifier' => 'CT-1000',
				'isDraft' => false,
				'version' => 2,
				'previousVersion' => 'ct-1',
			]],
			's1-a' => ['__schema' => 'statusType', 'data' => ['id' => 's1-a', 'caseType' => 'ct-1', 'name' => 'Ontvangen']],
			's1-b' => ['__schema' => 'statusType', 'data' => ['id' => 's1-b', 'caseType' => 'ct-1', 'name' => 'Ingetrokken']],
			's2-a' => ['__schema' => 'statusType', 'data' => ['id' => 's2-a', 'caseType' => 'ct-2', 'name' => 'Ontvangen']],
			's2-c' => ['__schema' => 'statusType', 'data' => ['id' => 's2-c', 'caseType' => 'ct-2', 'name' => 'In behandeling']],
			'pd-1' => ['__schema' => 'propertyDefinition', 'data' => ['id' => 'pd-1', 'caseType' => 'ct-1', 'name' => 'kenteken']],
			'pd-2' => ['__schema' => 'propertyDefinition', 'data' => ['id' => 'pd-2', 'caseType' => 'ct-1', 'name' => 'oppervlakte']],
			'pd-3' => ['__schema' => 'propertyDefinition', 'data' => ['id' => 'pd-3', 'caseType' => 'ct-2', 'name' => 'kenteken']],
			'pd-4' => ['__schema' => 'propertyDefinition', 'data' => ['id' => 'pd-4', 'caseType' => 'ct-2', 'name' => 'bouwjaar']],
			'wf-2' => ['__schema' => 'workflowTemplate', 'data' => ['id' => 'wf-2', 'caseType' => 'ct-2', 'isActive' => true, 'version' => 4]],
			'case-1' => ['__schema' => 'case', 'data' => [
				'id' => 'case-1',
				'caseType' => 'ct-1',
				'status' => 's1-a',
				// THE REGISTER'S SHAPE: a list of {propertyDefinition, name,
				// value}. This fixture used to be a name-keyed map, which is
				// the shape the diff read and no live case has.
				'properties' => [
					['propertyDefinition' => 'pd-1', 'name' => 'kenteken', 'value' => 'AB-12-CD'],
					['propertyDefinition' => 'pd-2', 'name' => 'oppervlakte', 'value' => 42],
				],
			]],
		];
		$this->writes = [];
	}//end setUp()

	/**
	 * The service under test, over the in-memory store.
	 *
	 * @return CaseVersionMove The service.
	 */
	private function service(): CaseVersionMove {
		$objectService = $this->objectService();

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_type_schema' => 'caseType',
					'status_type_schema' => 'statusType',
					'property_definition_schema' => 'propertyDefinition',
					'workflow_template_schema' => 'workflowTemplate',
					default => $default,
				};
			}
		);

		$store = new CaseTypeStore($settings);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');

		$chain = new CaseTypeVersionChain(store: $store, payloads: new DerivedCaseTypePayload(), text: new TranslatedText(l10n: $l10n));

		return new CaseVersionMove(
			settingsService: $settings,
			store: $store,
			chain: $chain,
			diff: new CaseVersionDiff(
				store: $store,
				resolver: new CaseTypeResolver(store: $store),
				chain: $chain,
				answers: new CaseAnswerReader(store: $store, converter: $this->rebindConverter()),
				text: new TranslatedText(l10n: $l10n),
			),
			logger: new NullLogger(),
		);
	}//end service()

	/**
	 * An in-memory OpenRegister object service over the seeded store.
	 *
	 * @return object The fake.
	 */
	private function objectService(): object {
		return new class($this->store, $this->writes) {
			/**
			 * @param array<string, array{__schema: string, data: array<string, mixed>}> $store  The store.
			 * @param array<int, array<string, mixed>>                                   $writes The recorded writes.
			 */
			public function __construct(
				private array &$store,
				private array &$writes,
			) {
			}//end __construct()

			/**
			 * Read one object.
			 *
			 * @param string $id       The id.
			 * @param mixed  $register The register.
			 * @param mixed  $schema   The schema.
			 *
			 * @return array<string, mixed>|null The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$entry = ($this->store[$id] ?? null);
				if ($entry === null || ($schema !== null && $entry['__schema'] !== $schema)) {
					return null;
				}

				return $entry['data'];
			}//end find()

			/**
			 * Search one schema on its bare filter keys.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function searchObjects(array $query): array {
				$schema = (string)($query['@self']['schema'] ?? '');
				$filters = $query;
				unset($filters['@self'], $filters['_limit']);

				$found = [];
				foreach ($this->store as $entry) {
					if ($entry['__schema'] !== $schema) {
						continue;
					}

					$matches = true;
					foreach ($filters as $key => $value) {
						$own = (string)($entry['data'][$key] ?? '');
						if ($value === 'IS NULL') {
							$matches = ($matches === true && $own === '');
							continue;
						}

						$matches = ($matches === true && $own === (string)$value);
					}

					if ($matches === true) {
						$found[] = $entry['data'];
					}
				}

				return $found;
			}//end searchObjects()

			/**
			 * Record a write and apply it to the store.
			 *
			 * @param string               $objectId      The object id.
			 * @param array<string, mixed> $data          The object's complete new data.
			 * @param bool                 $_rbac         Apply register RBAC.
			 * @param bool                 $_multitenancy Apply organisation scoping.
			 *
			 * @return array<string, mixed> The object.
			 */
			public function updateObject(string $objectId, array $data, bool $_rbac = true, bool $_multitenancy = true): array {
				$schema = (string)($this->store[$objectId]['__schema'] ?? '');
				$this->writes[] = ['schema' => $schema, 'id' => $objectId, 'object' => $data];
				$this->store[$objectId] = ['__schema' => $schema, 'data' => $data];

				return $data;
			}//end updateObject()
		};
	}//end objectService()

	/**
	 * The chain offers the other published version, and not the case's own.
	 *
	 * @return void
	 */
	public function testTheOptionsOfferTheOtherVersion(): void {
		$options = $this->service()->options(caseId: 'case-1');

		self::assertSame(1, $options['current']['version']);
		self::assertCount(1, $options['targets']);
		self::assertSame('ct-2', $options['targets'][0]['id']);
	}//end testTheOptionsOfferTheOtherVersion()

	/**
	 * A draft version is never offered as somewhere to move a running case to.
	 *
	 * @return void
	 */
	public function testADraftVersionIsNotOffered(): void {
		$this->store['ct-3'] = ['__schema' => 'caseType', 'data' => [
			'id' => 'ct-3',
			'title' => 'Bezwaar',
			'identifier' => 'CT-1000',
			'isDraft' => true,
			'version' => 3,
			'previousVersion' => 'ct-2',
		]];

		$targets = $this->service()->options(caseId: 'case-1')['targets'];

		self::assertSame(['ct-2'], array_column($targets, 'id'));
	}//end testADraftVersionIsNotOffered()

	/**
	 * The preview says where the case lands and what the version changes.
	 *
	 * @return void
	 */
	public function testThePreviewNamesTheLandingStatusAndTheDifferences(): void {
		$preview = $this->service()->preview(caseId: 'case-1', targetCaseTypeId: 'ct-2');

		self::assertTrue($preview['canMove']);
		self::assertSame('Ontvangen', $preview['status']['to']);
		self::assertSame('s2-a', $preview['status']['targetStatusId']);
		self::assertSame(['In behandeling'], $preview['statuses']['added']);
		self::assertSame(['Ingetrokken'], $preview['statuses']['removed']);
		self::assertSame(['bouwjaar'], $preview['fields']['added']);
		self::assertSame(['oppervlakte'], $preview['fields']['removed']);
	}//end testThePreviewNamesTheLandingStatusAndTheDifferences()

	/**
	 * 🔴 The preview separates the dropped fields this case has ANSWERED.
	 *
	 * A list of every dropped field buries the answers about to be lost among
	 * fields nobody filled in. This case has a value for `oppervlakte` and the
	 * other version does not carry it, which is the sentence the dialog shows.
	 *
	 * @return void
	 */
	public function testThePreviewSeparatesTheAnswersAboutToBeLost(): void {
		$preview = $this->service()->preview(caseId: 'case-1', targetCaseTypeId: 'ct-2');

		self::assertSame(['oppervlakte'], $preview['fields']['answered']);

		// An empty answer is not an answer, so it is not reported as a loss.
		$this->store['case-1']['data']['properties'][1]['value'] = '';
		self::assertSame([], $this->service()->preview(caseId: 'case-1', targetCaseTypeId: 'ct-2')['fields']['answered']);
	}//end testThePreviewSeparatesTheAnswersAboutToBeLost()

	/**
	 * 🔴 Status names stored as language maps still map by their text.
	 *
	 * `statusType.name` is `translatable`, so the rows carry `{"nl": "..."}`.
	 * Cast to a string every name read "Array", every status of a version
	 * collapsed onto that one key, and the landing status was a guess.
	 *
	 * @return void
	 */
	public function testLanguageMapStatusNamesMapByTheirText(): void {
		foreach (['s1-a', 's1-b', 's2-a', 's2-c'] as $id) {
			$this->store[$id]['data']['name'] = ['nl' => $this->store[$id]['data']['name']];
		}

		$this->store['ct-2']['data']['title'] = ['nl' => 'Parkeervergunning', 'en' => 'Parking permit'];
		self::assertSame('Parking permit', $this->service()->options(caseId: 'case-1')['targets'][0]['title']);

		$preview = $this->service()->preview(caseId: 'case-1', targetCaseTypeId: 'ct-2');

		self::assertSame('Ontvangen', $preview['status']['from']);
		self::assertSame('Ontvangen', $preview['status']['to']);
		self::assertSame('s2-a', $preview['status']['targetStatusId']);
		self::assertSame(['In behandeling'], $preview['statuses']['added']);
		self::assertSame(['Ingetrokken'], $preview['statuses']['removed']);
	}//end testLanguageMapStatusNamesMapByTheirText()

	/**
	 * 🔴 A status the other version does not carry refuses the move BY NAME.
	 *
	 * The name is the only thing the person reading the refusal can act on:
	 * they either add that status to the version or move the case on first.
	 *
	 * @return void
	 */
	public function testAnUnmappableStatusRefusesTheMoveAndNamesIt(): void {
		$this->store['case-1']['data']['status'] = 's1-b';

		$preview = $this->service()->preview(caseId: 'case-1', targetCaseTypeId: 'ct-2');

		self::assertFalse($preview['canMove']);
		self::assertStringContainsString('Ingetrokken', $preview['refusals'][0]);

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('status_does_not_exist_in_target_version');
		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Correctie', actorUid: 'ruben');
	}//end testAnUnmappableStatusRefusesTheMoveAndNamesIt()

	/**
	 * The refusal a caller can show names the status too, not only the rule.
	 *
	 * @return void
	 */
	public function testTheRefusalSentenceNamesTheStatus(): void {
		$this->store['case-1']['data']['status'] = 's1-b';

		try {
			$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Correctie', actorUid: 'ruben');
			self::fail('the move was not refused');
		} catch (RefusedException $e) {
			self::assertStringContainsString('Ingetrokken', $e->getSentence());
			self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $e->getStatus());
		}
	}//end testTheRefusalSentenceNamesTheStatus()

	/**
	 * A refused move leaves the case on the version it was on.
	 *
	 * The refusal is only half the promise: nothing may have been written
	 * before it, so the case still names version 1 and its own status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md#a-status-the-target-version-dropped-refuses-the-move
	 */
	public function testARefusedMoveLeavesTheCaseOnItsVersion(): void {
		$this->store['case-1']['data']['status'] = 's1-b';

		try {
			$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Correctie', actorUid: 'ruben');
			self::fail(message: 'the move was not refused');
		} catch (RefusedException $e) {
			self::assertStringContainsString(needle: 'Ingetrokken', haystack: $e->getSentence());
		}

		self::assertSame(expected: [], actual: $this->writes);
		self::assertSame(expected: 'ct-1', actual: $this->store['case-1']['data']['caseType']);
		self::assertSame(expected: 's1-b', actual: $this->store['case-1']['data']['status']);
	}//end testARefusedMoveLeavesTheCaseOnItsVersion()

	/**
	 * The move writes the case type, the status and the workflow pin.
	 *
	 * @return void
	 */
	public function testTheMoveRebindsTheCaseAndItsWorkflow(): void {
		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Nieuwe regels', actorUid: 'ruben');

		$case = $this->store['case-1']['data'];
		self::assertSame('ct-2', $case['caseType']);
		self::assertSame('s2-a', $case['status']);
		self::assertSame('wf-2', $case['workflowTemplate']);
		self::assertSame(4, $case['workflowVersion']);
	}//end testTheMoveRebindsTheCaseAndItsWorkflow()

	/**
	 * The move is recorded on the case, with both versions and the reason.
	 *
	 * "The case type changed" with nothing beside it sends the next person
	 * digging through the store to work out what it used to be.
	 *
	 * @return void
	 */
	public function testTheMoveIsRecordedWithBothVersionsAndTheReason(): void {
		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Nieuwe regels', actorUid: 'ruben');

		$activity = json_decode($this->store['case-1']['data']['activity'], true);
		$entry = end($activity);

		self::assertSame('case-type-version-move', $entry['type']);
		self::assertSame('ct-1', $entry['fromCaseType']);
		self::assertSame('ct-2', $entry['toCaseType']);
		self::assertSame(1, $entry['fromVersion']);
		self::assertSame(2, $entry['toVersion']);
		self::assertSame('Nieuwe regels', $entry['reason']);
		self::assertSame('ruben', $entry['actor']);
		self::assertSame(['oppervlakte'], $entry['fieldsRemoved']);
	}//end testTheMoveIsRecordedWithBothVersionsAndTheReason()

	/**
	 * A move with no reason is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAMoveWithoutAReasonIsRefused(): void {
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('version_move_needs_a_reason');

		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: '   ', actorUid: 'ruben');
	}//end testAMoveWithoutAReasonIsRefused()

	/**
	 * 🔴 A case type that is not another VERSION of this one is refused.
	 *
	 * Moving a case to a different case type changes the vocabulary rather than
	 * its edition. That is a rebind, it owes a mapping of its own, and
	 * `case-type-rebind` owns it.
	 *
	 * @return void
	 */
	public function testAnotherCaseTypeEntirelyIsRefused(): void {
		$this->store['other-1'] = ['__schema' => 'caseType', 'data' => [
			'id' => 'other-1',
			'title' => 'Omgevingsvergunning',
			'identifier' => 'CT-2000',
			'isDraft' => false,
			'version' => 1,
		]];

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('version_move_crosses_case_types');

		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'other-1', reason: 'Verkeerd type', actorUid: 'ruben');
	}//end testAnotherCaseTypeEntirelyIsRefused()

	/**
	 * Moving a case to the version it is already on is refused.
	 *
	 * @return void
	 */
	public function testMovingToTheVersionItIsAlreadyOnIsRefused(): void {
		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('version_move_to_itself');

		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-1', reason: 'Nergens heen', actorUid: 'ruben');
	}//end testMovingToTheVersionItIsAlreadyOnIsRefused()

	/**
	 * 🔴 The answer says the engine run did NOT move with the case.
	 *
	 * The case moves onto the target version's own workflow template, which is
	 * what dossiq owns. The run the engine has in flight stays pinned to the
	 * flow definition version it was queued against, because moving one is
	 * openregister's `migrate-run-between-versions`, specified there and not
	 * yet shipped. A move that quietly left the run where it was and reported
	 * plain success is the silent half-write this sentence prevents.
	 *
	 * @return void
	 */
	public function testTheAnswerSaysTheEngineRunDidNotMove(): void {
		$result = $this->service()->move(
			caseId: 'case-1',
			targetCaseTypeId: 'ct-2',
			reason: 'Nieuwe regels',
			actorUid: 'ruben'
		);

		self::assertTrue($result['moved']);
		self::assertFalse($result['run']['moved']);
		self::assertStringContainsString('migrate-run-between-versions', $result['run']['reason']);
	}//end testTheAnswerSaysTheEngineRunDidNotMove()

	/**
	 * A case whose case type names nothing has no chain to move along.
	 *
	 * @return void
	 */
	public function testACaseWithNoCaseTypeIsRefused(): void {
		$this->store['case-1']['data']['caseType'] = '';

		$this->expectException(RefusedException::class);
		$this->expectExceptionMessage('case_has_no_case_type');

		$this->service()->options(caseId: 'case-1');
	}//end testACaseWithNoCaseTypeIsRefused()
	/**
	 * A move that names no target version is refused before the diff is read.
	 *
	 * @return void
	 */
	public function testAMoveWithNoTargetIsRefused(): void {
		try {
			$this->service()->preview(caseId: 'case-1', targetCaseTypeId: '');
			self::fail('a preview without a target was not refused');
		} catch (RefusedException $e) {
			self::assertSame('version-move-target-missing', $e->getRule());
			self::assertSame('Name the version this case should move to.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $e->getStatus());
		}

		self::assertSame([], $this->writes);
	}//end testAMoveWithNoTargetIsRefused()

	/**
	 * The journal appends to an activity log stored as a JSON string.
	 *
	 * The register keeps `activity` as text, so the entries already there have
	 * to survive the move; an append that started a fresh list would erase the
	 * case's history.
	 *
	 * @return void
	 */
	public function testTheMoveAppendsToAnActivityLogStoredAsJson(): void {
		$this->store['case-1']['data']['activity'] = json_encode([['type' => 'created', 'actor' => 'anna']]);

		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Nieuwe regels', actorUid: 'ruben');

		$activity = $this->storedActivity();
		self::assertCount(2, $activity);
		self::assertSame(['type' => 'created', 'actor' => 'anna'], $activity[0]);
		self::assertSame('case-type-version-move', $activity[1]['type']);
		self::assertSame('Ontvangen', $activity[1]['status']);
	}//end testTheMoveAppendsToAnActivityLogStoredAsJson()

	/**
	 * The journal appends to an activity log that arrives as an array too.
	 *
	 * @return void
	 */
	public function testTheMoveAppendsToAnActivityLogStoredAsAnArray(): void {
		$this->store['case-1']['data']['activity'] = [['type' => 'created', 'actor' => 'anna']];

		$this->service()->move(caseId: 'case-1', targetCaseTypeId: 'ct-2', reason: 'Nieuwe regels', actorUid: 'ruben');

		$activity = $this->storedActivity();
		self::assertCount(2, $activity);
		self::assertSame('created', $activity[0]['type']);
		self::assertSame('ruben', $activity[1]['actor']);
	}//end testTheMoveAppendsToAnActivityLogStoredAsAnArray()

	/**
	 * A case that does not exist is refused as not found, not answered empty.
	 *
	 * @return void
	 */
	public function testAMissingCaseIsRefusedAsNotFound(): void {
		try {
			$this->service()->options(caseId: 'no-such-case');
			self::fail('a missing case was not refused');
		} catch (RefusedException $e) {
			self::assertSame('case-not-found', $e->getRule());
			self::assertSame('This case could not be found.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $e->getStatus());
		}
	}//end testAMissingCaseIsRefusedAsNotFound()

	/**
	 * A store that throws on read is indeterminate, and keeps the cause.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseIsIndeterminate(): void {
		$cause = new \RuntimeException('database gone');
		$objectService = new class($cause) {
			/**
			 * @param \RuntimeException $cause What every read throws.
			 */
			public function __construct(private \RuntimeException $cause) {
			}//end __construct()

			/**
			 * Always fails.
			 *
			 * @param string $id       The id.
			 * @param mixed  $register The register.
			 * @param mixed  $schema   The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options?->register;
				$schema = $options?->schema;
				throw $this->cause;
			}//end find()
		};

		try {
			$this->serviceOver(objectService: $objectService)->options(caseId: 'case-1');
			self::fail('an unreadable case was not refused');
		} catch (RefusedException $e) {
			self::assertSame('case-unreadable', $e->getRule());
			self::assertSame('This case could not be read, so it was not moved.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			self::assertSame($cause, $e->getPrevious());
		}
	}//end testAnUnreadableCaseIsIndeterminate()

	/**
	 * A failing write is refused as indeterminate, never reported as moved.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsRefusedAndNotReportedAsMoved(): void {
		$inner = $this->objectService();
		$cause = new \RuntimeException('disk full');
		$objectService = new class($inner, $cause) {
			/**
			 * @param object             $inner The in-memory store for reads.
			 * @param \RuntimeException $cause What every write throws.
			 */
			public function __construct(private object $inner, private \RuntimeException $cause) {
			}//end __construct()

			/**
			 * Read through.
			 *
			 * @param string $id       The id.
			 * @param mixed  $register The register.
			 * @param mixed  $schema   The schema.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				return $this->inner->find($id, $options);
			}//end find()

			/**
			 * Search through.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query): array {
				return $this->inner->searchObjects($query);
			}//end searchObjects()

			/**
			 * Always fails.
			 *
			 * @param string               $objectId The id.
			 * @param array<string, mixed> $data     The data.
			 *
			 * @return array<string, mixed>
			 */
			public function updateObject(string $objectId, array $data): array {
				throw $this->cause;
			}//end updateObject()
		};

		try {
			$this->serviceOver(objectService: $objectService)->move(
				caseId: 'case-1',
				targetCaseTypeId: 'ct-2',
				reason: 'Nieuwe regels',
				actorUid: 'ruben'
			);
			self::fail('a failed write was reported as a move');
		} catch (RefusedException $e) {
			self::assertSame('version-move-not-written', $e->getRule());
			self::assertSame('The case was not moved, because the change could not be saved.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			self::assertSame($cause, $e->getPrevious());
		}

		self::assertSame('ct-1', $this->store['case-1']['data']['caseType']);
	}//end testAFailedWriteIsRefusedAndNotReportedAsMoved()

	/**
	 * Without OpenRegister the move is indeterminate, before anything is read.
	 *
	 * @return void
	 */
	public function testNoObjectServiceIsIndeterminate(): void {
		try {
			$this->serviceOver(objectService: null)->options(caseId: 'case-1');
			self::fail('a missing object service was not refused');
		} catch (RefusedException $e) {
			self::assertSame('case-store-unavailable', $e->getRule());
			self::assertSame('The case register could not be reached, so nothing was moved.', $e->getSentence());
			self::assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
		}
	}//end testNoObjectServiceIsIndeterminate()

	/**
	 * The service over a given object service, with the same configuration.
	 *
	 * @param object|null $objectService The object service, or null for none.
	 *
	 * @return CaseVersionMove The service.
	 */
	private function serviceOver(?object $objectService): CaseVersionMove {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'dossiq',
					'case_schema' => 'case',
					'case_type_schema' => 'caseType',
					'status_type_schema' => 'statusType',
					'property_definition_schema' => 'propertyDefinition',
					'workflow_template_schema' => 'workflowTemplate',
					default => $default,
				};
			}
		);

		$store = new CaseTypeStore($settings);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');
		$chain = new CaseTypeVersionChain(store: $store, payloads: new DerivedCaseTypePayload(), text: new TranslatedText(l10n: $l10n));

		return new CaseVersionMove(
			settingsService: $settings,
			store: $store,
			chain: $chain,
			diff: new CaseVersionDiff(
				store: $store,
				resolver: new CaseTypeResolver(store: $store),
				chain: $chain,
				answers: new CaseAnswerReader(store: $store, converter: $this->rebindConverter()),
				text: new TranslatedText(l10n: $l10n),
			),
			logger: new NullLogger(),
		);
	}//end serviceOver()
	/**
	 * The case's activity journal as the move stored it: a JSON string, decoded.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function storedActivity(): array {
		$stored = ($this->store['case-1']['data']['activity'] ?? null);
		self::assertIsString($stored);
		$activity = json_decode($stored, true);
		self::assertIsArray($activity);

		return $activity;
	}//end storedActivity()
}//end class
