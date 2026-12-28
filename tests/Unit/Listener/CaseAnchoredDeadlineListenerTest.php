<?php

/**
 * CaseAnchoredDeadlineListener unit tests.
 *
 * The resolver is the real one over a fixed store, so an inherited rule is
 * found the way production finds it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Listener\CaseAnchoredDeadlineListener;
use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Service\CaseTypeResolver;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\CaseAnchoredDeadlineListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\AnchoredDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\InheritedRowValues::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class CaseAnchoredDeadlineListenerTest extends TestCase {

	/**
	 * A window type, a chain type, a child of the chain type and a type without a rule.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const STORED = [
		'inschrijving' => [
			'id' => 'inschrijving',
			'title' => 'Inschrijving',
			'processingDeadline' => 'P5D',
			'deadlineRule' => [
				'opensAt' => ['anchor' => 'startdatumOnderneming', 'offset' => '-P7D', 'label' => 'Een week voor de start'],
				'terms' => [['anchor' => 'startdatumOnderneming', 'offset' => 'P7D', 'label' => 'Een week na de start']],
			],
		],
		'jaarrekening' => [
			'id' => 'jaarrekening',
			'title' => 'Jaarrekening',
			'processingDeadline' => 'P1Y',
			'deadlineRule' => [
				'terms' => [
					['anchor' => 'vaststellingsdatum', 'offset' => 'P8D', 'label' => 'Binnen 8 dagen na vaststelling'],
					['anchor' => 'einddatumBoekjaar', 'offset' => 'P12M', 'label' => 'Uiterlijk 12 maanden na einde boekjaar'],
				],
			],
		],
		'jaarrekening-kind' => ['id' => 'jaarrekening-kind', 'title' => 'Jaarrekening (kind)', 'parentCaseType' => 'jaarrekening'],
		'los' => ['id' => 'los', 'title' => 'Los', 'processingDeadline' => 'P8W'],
		'inschrijving-werkdag' => [
			'id' => 'inschrijving-werkdag',
			'title' => 'Inschrijving (werkdag)',
			'processingDeadline' => 'P5D',
			'deadlineRule' => [
				'rollToWorkingDay' => true,
				'opensAt' => ['anchor' => 'startdatumOnderneming', 'offset' => '-P7D', 'label' => 'Een week voor de start'],
				'terms' => [['anchor' => 'startdatumOnderneming', 'offset' => 'P7D', 'label' => 'Een week na de start']],
			],
		],
	];

	/**
	 * Build the listener over a fixed store of case types.
	 *
	 * @param TermTimerServiceInterface|null $calendar The term-end roll, when the test needs one.
	 *
	 * @return CaseAnchoredDeadlineListener The listener.
	 */
	private function listener(?TermTimerServiceInterface $calendar = null): CaseAnchoredDeadlineListener {
		$objectService = new class(self::STORED) {
			/**
			 * @param array<string, array<string, mixed>> $stored Case types, keyed by id.
			 */
			public function __construct(private array $stored) {
			}

			/**
			 * Read one object by id.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The register and schema.
			 * @param bool                   $_rbac         Unused.
			 * @param bool                   $_multitenancy Unused.
			 *
			 * @return array<string, mixed> The row, or an empty array.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return ($this->stored[$id] ?? []);
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_type_schema' => 'case-type-schema-id',
				'case_schema' => 'case-schema-id',
				default => $default,
			}
		);

		return new CaseAnchoredDeadlineListener(
			settingsService: $settings,
			resolver: new CaseTypeResolver(store: new CaseTypeStore(settingsService: $settings)),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			calendar: $calendar);
	}//end listener()

	/**
	 * A case about to be created.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 * @param TermTimerServiceInterface|null $calendar The term-end roll, when the test needs one.
	 *
	 * @return ObjectCreatingEvent The event, after the listener ran.
	 */
	private function create(array $payload, string $schemaId = 'case-schema-id', ?TermTimerServiceInterface $calendar = null): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('case-1');

		$event = new ObjectCreatingEvent($entity);
		$this->listener(calendar: $calendar)->handle($event);

		return $event;
	}//end create()

	/**
	 * The window: 24 November to 8 December for a start on 1 December.
	 *
	 * @return void
	 */
	public function testAWindowCaseGetsBothEdges(): void {
		$event = $this->create(
			payload: [
				'caseType' => 'inschrijving',
				'startDate' => '2026-11-25',
				'deadline' => '2026-11-30',
				'properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-01']],
			]
		);

		$data = $event->getModifiedData();
		$this->assertSame(expected: '2026-12-08', actual: $data['deadline']);
		$this->assertSame(expected: '2026-11-24', actual: $data['deadlineOpensAt']);
		$this->assertSame(expected: ['Een week voor de start', 'Een week na de start'], actual: array_column($data['deadlineBasis'], 'label'));
	}//end testAWindowCaseGetsBothEdges()

	/**
	 * Filling in the adoption date on an update moves the deadline forward.
	 *
	 * @return void
	 */
	public function testAChangedAnchorMovesTheDeadline(): void {
		$before = $this->create(
			payload: ['caseType' => 'jaarrekening', 'properties' => [['name' => 'einddatumBoekjaar', 'value' => '2025-12-31']]]
		);
		$this->assertSame(expected: '2026-12-31', actual: $before->getModifiedData()['deadline']);

		$entity = new ObjectEntity();
		$entity->setObject(
			[
				'caseType' => ['id' => 'jaarrekening'],
				'deadline' => '2026-12-31',
				'properties' => [
					['name' => 'einddatumBoekjaar', 'value' => '2025-12-31'],
					['name' => 'vaststellingsdatum', 'value' => '2026-10-31'],
				],
			]
		);
		$entity->setSchema('case-schema-id');
		$entity->setUuid('case-1');

		$event = new ObjectUpdatingEvent($entity, null);
		$event->setModifiedData(['note' => 'set by another listener']);
		$this->listener()->handle($event);

		$data = $event->getModifiedData();
		$this->assertSame(expected: 'set by another listener', actual: $data['note']);
		$this->assertSame(expected: '2026-11-08', actual: $data['deadline']);
		$this->assertSame(expected: [true, false], actual: array_column($data['deadlineBasis'], 'decides'));
	}//end testAChangedAnchorMovesTheDeadline()

	/**
	 * A child case type inherits its parent's rule.
	 *
	 * @return void
	 */
	public function testAChildInheritsTheRule(): void {
		$event = $this->create(
			payload: ['caseType' => 'jaarrekening-kind', 'properties' => [['name' => 'einddatumBoekjaar', 'value' => '2025-06-30']]]
		);

		$this->assertSame(expected: '2026-06-30', actual: $event->getModifiedData()['deadline'] ?? null);
	}//end testAChildInheritsTheRule()

	/**
	 * Without any anchor date the calculated fallback stands, and the basis is still written.
	 *
	 * @return void
	 */
	public function testWithoutAnAnchorDateTheFallbackStands(): void {
		$data = $this->create(payload: ['caseType' => 'inschrijving', 'startDate' => '2026-11-25'])->getModifiedData();

		$this->assertArrayNotHasKey(key: 'deadline', array: $data);
		$this->assertSame(expected: '', actual: $data['deadlineOpensAt']);
		$this->assertCount(expectedCount: 2, haystack: $data['deadlineBasis']);
	}//end testWithoutAnAnchorDateTheFallbackStands()

	/**
	 * A type without a rule, another schema and a case without a type are left alone.
	 *
	 * @return void
	 */
	public function testEverythingElseIsLeftAlone(): void {
		$this->assertSame(expected: [], actual: $this->create(payload: ['caseType' => 'los', 'startDate' => '2026-09-11'])->getModifiedData());
		$this->assertSame(expected: [], actual: $this->create(payload: ['caseType' => 'inschrijving'], schemaId: 'other-schema')->getModifiedData());
		$this->assertSame(expected: [], actual: $this->create(payload: ['startDate' => '2026-09-11'])->getModifiedData());

		$this->listener()->handle(new Event());
	}//end testEverythingElseIsLeftAlone()

	/**
	 * A rule with rollToWorkingDay sends its term end through the calendar the listener was given.
	 *
	 * @return void
	 */
	public function testARollingRuleEndsOnAWorkingDay(): void {
		$calendar = $this->createMock(originalClassName: TermTimerServiceInterface::class);
		$calendar->expects($this->once())
			->method('rollTermEndFor')
			->with(new DateTimeImmutable('2026-12-12'), ['rollToWorkingDay' => true])
			->willReturn(new DateTimeImmutable('2026-12-14'));

		$data = $this->create(
			payload: [
				'caseType' => 'inschrijving-werkdag',
				'properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-05']],
			],
			calendar: $calendar
		)->getModifiedData();

		$this->assertSame(expected: '2026-12-14', actual: $data['deadline']);
		$this->assertSame(expected: '2026-11-28', actual: $data['deadlineOpensAt']);
		$this->assertSame(expected: '2026-12-12', actual: $data['deadlineBasis'][1]['countedDate']);
	}//end testARollingRuleEndsOnAWorkingDay()

	/**
	 * The rule runs after the inherited deadline and before the statutory term, which still wins.
	 *
	 * @return void
	 */
	public function testItRunsBetweenTheInheritedDeadlineAndTheStatutoryTerm(): void {
		$anchored = CaseTypeListenerRegistrar::ANCHORED_DEADLINE_PRIORITY;
		$this->assertLessThan(expected: CaseTypeListenerRegistrar::INHERITED_DEADLINE_PRIORITY, actual: $anchored);
		$this->assertGreaterThan(expected: CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY, actual: $anchored);
	}//end testItRunsBetweenTheInheritedDeadlineAndTheStatutoryTerm()
}//end class
