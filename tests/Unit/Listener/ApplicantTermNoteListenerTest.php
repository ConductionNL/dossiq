<?php

/**
 * ApplicantTermNoteListener unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Listener\ApplicantTermNoteListener;
use OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\ApplicantTermNote;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\Dossiq\Service\Term\TermInstanceStore;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use OCA\Dossiq\Tests\Unit\Service\FakeTermijnStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A case save carries what the applicant is told about the term, through the
 * two real listeners in the order they are registered.
 */
#[CoversClass(\OCA\Dossiq\Listener\ApplicantTermNoteListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\ApplicantTermNote::class)]
#[UsesClass(\OCA\Dossiq\Listener\CaseDeadlineFollowsTermListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\CaseDeadlineMirror::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermInstanceStore::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseTypeReader::class)]
#[UsesTrait(\OCA\Dossiq\Service\Archival\ReadsConfiguredRows::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypePortalGuardRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeCarryRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\MirroredCaseDeadline::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\StatutoryTermReading::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\SettledTermMarks::class)]
class ApplicantTermNoteListenerTest extends TestCase {

	/**
	 * The store: term instances and case types.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * The statutory term's deadline listener, which runs first.
	 *
	 * @var CaseDeadlineFollowsTermListener
	 */
	private CaseDeadlineFollowsTermListener $deadline;

	/**
	 * The listener under test.
	 *
	 * @var ApplicantTermNoteListener
	 */
	private ApplicantTermNoteListener $listener;

	/**
	 * Wire both listeners over one store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeTermijnStore();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case-schema-id',
				'case_type_schema' => 'caseType',
				'termijn_instance_schema' => 'deadlineInstance',
				'status_type_schema' => 'statusType',
				default => '',
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$this->deadline = new CaseDeadlineFollowsTermListener(
			settingsService: $settings,
			mirror: new CaseDeadlineMirror(
				settingsService: $settings,
				store: new TermInstanceStore(settingsService: $settings, logger: $logger),
				logger: $logger,
			),
			logger: $logger,
		);
		$this->listener = new ApplicantTermNoteListener(
			settingsService: $settings,
			note: new ApplicantTermNote(),
			caseTypes: new CaseTypeReader($settings),
			logger: $logger,
		);

		$this->objects->seed('caseType', ['id' => 'ct-1', 'title' => 'Verzoek om informatie', 'extensionAllowed' => true, 'extensionPeriod' => 'P14D']);
	}//end setUp()

	/**
	 * Give the case a statutory term that ends on 3 November 2026.
	 *
	 * @return void
	 */
	private function seedTerm(): void {
		$this->objects->seed(
			'deadlineInstance',
			['id' => 't1', 'case' => 'case-1', 'status' => 'verlengd', 'endDateCurrent' => '2026-11-03', 'startDate' => '2026-09-22T10:00:00+02:00']
		);
	}//end seedTerm()

	/**
	 * A case about to be updated, after both listeners ran in their registered order.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectUpdatingEvent The event.
	 */
	private function update(array $payload, string $schemaId = 'case-schema-id'): ObjectUpdatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('case-1');

		$event = new ObjectUpdatingEvent($entity, null);
		$this->deadline->handle($event);
		$this->listener->handle($event);

		return $event;
	}//end update()

	/**
	 * A paused term says why and gives no date (scenario 1).
	 *
	 * @return void
	 */
	public function testAnOpenRequestWritesTheStandingSentenceAndClearsTheDate(): void {
		$this->seedTerm();
		$modified = $this->update([
			'caseType' => 'ct-1',
			'deadline' => '2026-10-20',
			'legalDecisionDate' => '2026-10-20',
			'termNote' => '',
			'waitingOnApplicant' => true,
			'waitingOnApplicantSince' => '2026-10-06T09:12:00+02:00',
		])->getModifiedData();

		self::assertSame(
			'De termijn staat stil sinds 6 oktober 2026. Hij loopt weer zodra wij uw antwoord hebben.',
			$modified['termNote']
		);
		self::assertArrayHasKey('legalDecisionDate', $modified);
		self::assertNull($modified['legalDecisionDate']);
		self::assertSame('2026-11-03', $modified['deadline'], 'The deadline listener\'s own write survives.');
	}//end testAnOpenRequestWritesTheStandingSentenceAndClearsTheDate()

	/**
	 * An extension is told with its reason, and the date is the deadline the term decides (scenario 2).
	 *
	 * @return void
	 */
	public function testAnExtensionWritesItsReasonAndTheTermsDeadline(): void {
		$this->seedTerm();
		$modified = $this->update([
			'caseType' => 'ct-1',
			// The payload still carries the calculated date; the term decides.
			'deadline' => '2026-10-20',
			'extensionCount' => 1,
			'activity' => (string)json_encode([['type' => 'extend', 'reason' => 'Wij moeten derden om hun mening vragen.', 'newEndDate' => '2026-11-03']]),
		])->getModifiedData();

		self::assertSame(
			'Wij hebben de termijn met twee weken verlengd. De reden: Wij moeten derden om hun mening vragen.',
			$modified['termNote']
		);
		self::assertSame('2026-11-03', $modified['legalDecisionDate']);
	}//end testAnExtensionWritesItsReasonAndTheTermsDeadline()

	/**
	 * The request closes: the sentence goes and the date comes back.
	 *
	 * @return void
	 */
	public function testAClosedRequestClearsTheSentenceAndBringsTheDateBack(): void {
		$this->seedTerm();
		$modified = $this->update([
			'caseType' => 'ct-1',
			'deadline' => '2026-11-03',
			'statutoryDeadline' => '2026-11-03',
			'termNote' => 'De termijn staat stil sinds 6 oktober 2026. Hij loopt weer zodra wij uw antwoord hebben.',
			'legalDecisionDate' => null,
			'waitingOnApplicant' => false,
			'waitingOnApplicantSince' => null,
		])->getModifiedData();

		self::assertSame('', $modified['termNote']);
		self::assertSame('2026-11-03', $modified['legalDecisionDate']);
	}//end testAClosedRequestClearsTheSentenceAndBringsTheDateBack()

	/**
	 * A save that changes nothing about the term writes neither field.
	 *
	 * @return void
	 */
	public function testAnUnchangedNoteIsNotWrittenAgain(): void {
		$this->seedTerm();
		$modified = $this->update([
			'caseType' => 'ct-1',
			'title' => 'Nieuwe titel',
			'deadline' => '2026-11-03',
			'legalDecisionDate' => '2026-11-03',
			'termNote' => '',
		])->getModifiedData();

		self::assertArrayNotHasKey('termNote', $modified);
		self::assertArrayNotHasKey('legalDecisionDate', $modified);
	}//end testAnUnchangedNoteIsNotWrittenAgain()

	/**
	 * A case without a statutory term tells the date the save carries.
	 *
	 * @return void
	 */
	public function testACaseWithoutAStatutoryTermTellsTheDeadlineItCarries(): void {
		$modified = $this->update(['caseType' => 'ct-1', 'deadline' => '2026-12-01'])->getModifiedData();

		self::assertSame(['legalDecisionDate' => '2026-12-01'], $modified);
	}//end testACaseWithoutAStatutoryTermTellsTheDeadlineItCarries()

	/**
	 * The handler's planned end date reaches the case as the day of the planned decision.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-case-page-next-step/tasks.md#t02
	 */
	public function testThePlannedEndDateBecomesThePlannedDecisionDate(): void {
		$modified = $this->update(payload: [
			'caseType' => 'ct-1',
			'deadline' => '2026-12-01',
			'legalDecisionDate' => '2026-12-01',
			'termNote' => '',
			'plannedEndDate' => '2026-11-24T00:00:00+01:00',
		])->getModifiedData();

		self::assertSame(expected: ['plannedDecisionDate' => '2026-11-24'], actual: $modified);
	}//end testThePlannedEndDateBecomesThePlannedDecisionDate()

	/**
	 * Without a planned end date the planned decision date goes, and an unchanged one is not written again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-portal-case-page-next-step/tasks.md#t02
	 */
	public function testNoPlannedEndDateClearsThePlannedDecisionDate(): void {
		$cleared = $this->update(payload: [
			'caseType' => 'ct-1',
			'deadline' => '2026-12-01',
			'legalDecisionDate' => '2026-12-01',
			'termNote' => '',
			'plannedEndDate' => 'binnenkort',
			'plannedDecisionDate' => '2026-11-24',
		])->getModifiedData();
		$unchanged = $this->update(payload: [
			'caseType' => 'ct-1',
			'deadline' => '2026-12-01',
			'legalDecisionDate' => '2026-12-01',
			'termNote' => '',
			'plannedEndDate' => '2026-11-24',
			'plannedDecisionDate' => '2026-11-24',
		])->getModifiedData();

		$absent = $this->update(payload: [
			'caseType' => 'ct-1',
			'deadline' => '2026-12-01',
			'legalDecisionDate' => '2026-12-01',
			'termNote' => '',
			'plannedDecisionDate' => '2026-11-24',
		])->getModifiedData();

		self::assertSame(expected: ['plannedDecisionDate' => null], actual: $cleared);
		self::assertSame(expected: ['plannedDecisionDate' => null], actual: $absent, message: 'a case with no plannedEndDate at all loses its planned decision date');
		self::assertSame(expected: [], actual: $unchanged);
	}//end testNoPlannedEndDateClearsThePlannedDecisionDate()

	/**
	 * Another schema is left alone, on an update and on a create.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$paused = ['waitingOnApplicant' => true, 'waitingOnApplicantSince' => '2026-10-06'];

		self::assertSame(expected: [], actual: $this->update(payload: $paused, schemaId: 'other-schema')->getModifiedData());
		self::assertSame(expected: [], actual: $this->create(payload: $paused, schemaId: 'other-schema')->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * A case created with its dates, as an example set or an import writes it and never updates, carries
	 * the planned decision date, the date it is due and the standing sentence from its create alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-decision-date-and-the-state-of-the-term-req-wds-002
	 */
	public function testACreateCarriesTheDatesItIsCreatedWith(): void {
		$running = $this->create(payload: [
			'caseType' => 'ct-1',
			'deadline' => '2026-12-01',
			'plannedEndDate' => '2026-11-24',
		])->getModifiedData();
		$paused  = $this->create(payload: [
			'caseType' => 'ct-1',
			'plannedEndDate' => '2026-11-24',
			'waitingOnApplicant' => true,
			'waitingOnApplicantSince' => '2026-10-06T09:12:00+02:00',
		])->getModifiedData();

		self::assertSame(expected: '2026-11-24', actual: $running['plannedDecisionDate']);
		self::assertSame(expected: '2026-12-01', actual: $running['legalDecisionDate']);
		self::assertSame(expected: '2026-11-24', actual: $paused['plannedDecisionDate']);
		self::assertSame(
			expected: 'De termijn staat stil sinds 6 oktober 2026. Hij loopt weer zodra wij uw antwoord hebben.',
			actual: $paused['termNote']
		);
	}//end testACreateCarriesTheDatesItIsCreatedWith()

	/**
	 * A create event for a case, run through the listener.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectCreatingEvent The event.
	 */
	private function create(array $payload, string $schemaId = 'case-schema-id'): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject(object: $payload);
		$entity->setSchema(schema: $schemaId);
		$entity->setUuid(uuid: 'case-1');

		$event = new ObjectCreatingEvent(object: $entity);
		$this->listener->handle(event: $event);

		return $event;
	}//end create()

	/**
	 * The listener is registered on the create and the update, below the deadline it reads.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testItIsRegisteredBelowTheTermDeadline(): void {
		$registered = [];
		$dispatcher = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
		$dispatcher->method('addServiceListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$registered): void {
				$registered[] = [$event, $listener, $priority];
			}
		);

		// Subscribed from boot(); without an OpenRegister that takes a priority
		// (a separate process, so no stub of it) it is the plain service listener.
		(new \OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar())->subscribe(dispatcher: $dispatcher, via: new \OCA\Dossiq\Listener\Registrar\PrioritisedSubscription());

		self::assertContains([ObjectUpdatingEvent::class, ApplicantTermNoteListener::class, -120], $registered);
		self::assertContains(needle: [ObjectCreatingEvent::class, ApplicantTermNoteListener::class, -120], haystack: $registered);
		self::assertLessThan(
			CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY,
			CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY
		);
	}//end testItIsRegisteredBelowTheTermDeadline()
/**
	 * The applicant's words travel in English beside the Dutch: the status's
	 * public label in English and the term note in English.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	public function testTheWordsAreWrittenInEnglishBesideTheDutch(): void {
		$this->seedTerm();
		$this->objects->seed('statusType', ['id' => 'st-1', 'name' => ['nl' => 'Toets register B', 'en' => 'Check register B'], 'publicLabel' => ['nl' => 'In behandeling', 'en' => 'In progress'], 'description' => ['nl' => 'Intern', 'en' => 'Internal'], 'publicDescription' => ['nl' => 'Wij zoeken de documenten.', 'en' => 'We are looking for the documents.']]);
		$modified = $this->update([
			'caseType' => 'ct-1',
			'status' => 'st-1',
			'deadline' => '2026-10-20',
			'extensionCount' => 1,
			'activity' => (string)json_encode([['type' => 'extend', 'reason' => 'Wij moeten derden om hun mening vragen.', 'newEndDate' => '2026-11-03']]),
		])->getModifiedData();

		self::assertSame(
			['en' => ['statusPublicLabel' => 'In progress', 'statusPublicDescription' => 'We are looking for the documents.', 'termNote' => 'We extended the term by two weeks. The reason: Wij moeten derden om hun mening vragen.']],
			$modified['portalTranslations']
		);
	}//end testTheWordsAreWrittenInEnglishBesideTheDutch()

	/**
	 * A public label in Dutch only never lets the internal name speak English;
	 * a status without a public label speaks its name; unchanged words are not
	 * written again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	public function testOnlyThePublicLabelsLanguagesCount(): void {
		$this->seedTerm();
		$this->objects->seed('statusType', ['id' => 'st-nl', 'name' => ['nl' => 'Toets register B', 'en' => 'Check register B'], 'publicLabel' => ['nl' => 'In behandeling']]);
		$this->objects->seed('statusType', ['id' => 'st-name', 'name' => ['nl' => 'Ontvangen', 'en' => 'Received']]);
		$base = ['caseType' => 'ct-1', 'deadline' => '2026-11-03', 'legalDecisionDate' => '2026-11-03', 'termNote' => ''];

		$dutchOnly = $this->update(array_merge($base, ['status' => 'st-nl']))->getModifiedData();
		self::assertArrayNotHasKey('portalTranslations', $dutchOnly, 'No English words: nothing to write over the empty field.');

		$named = $this->update(array_merge($base, ['status' => 'st-name']))->getModifiedData();
		self::assertSame(['en' => ['statusPublicLabel' => 'Received']], $named['portalTranslations']);

		$again = $this->update(array_merge($base, ['status' => 'st-name', 'portalTranslations' => ['en' => ['statusPublicLabel' => 'Received']]]))->getModifiedData();
		self::assertArrayNotHasKey('portalTranslations', $again);
	}//end testOnlyThePublicLabelsLanguagesCount()

	/**
	 * Another event is ignored, and an object that cannot be read leaves the save as it was.
	 *
	 * @return void
	 */
	public function testAnotherEventOrAnUnreadableObjectWritesNothing(): void {
		$this->listener->handle(new \OCP\EventDispatcher\Event());

		$entity = $this->getMockBuilder(ObjectEntity::class)->onlyMethods(['jsonSerialize'])->getMock();
		$entity->method('jsonSerialize')->willThrowException(new \RuntimeException('broken'));
		$event = new ObjectUpdatingEvent($entity, null);
		$this->listener->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAnotherEventOrAnUnreadableObjectWritesNothing()

	/**
	 * A note that cannot be worked out is logged and the save goes on as it was carried.
	 *
	 * @return void
	 */
	public function testANoteThatCannotBeWorkedOutLeavesTheSaveAsItWas(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case-schema-id',
				'case_type_schema' => 'caseType',
				default => '',
			}
		);
		$note = $this->createMock(ApplicantTermNote::class);
		$note->expects(self::once())->method('fieldsFor')->willThrowException(new \RuntimeException('no sentence'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('could not be worked out'),
			['error' => 'no sentence']
		);
		$listener = new ApplicantTermNoteListener(
			settingsService: $settings,
			note: $note,
			caseTypes: new CaseTypeReader($settings),
			logger: $logger,
		);

		$entity = new ObjectEntity();
		$entity->setObject(['caseType' => 'ct-1', 'deadline' => '2026-10-20', 'termNote' => 'oud']);
		$entity->setSchema('case-schema-id');
		$entity->setUuid('case-1');
		$event = new ObjectUpdatingEvent($entity, null);
		$listener->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testANoteThatCannotBeWorkedOutLeavesTheSaveAsItWas()

	/**
	 * The status id is read from a reference, an expanded object or nothing usable.
	 *
	 * @return void
	 */
	public function testTheStatusIdIsReadFromEveryShape(): void {
		$statusId = new \ReflectionMethod($this->listener, 'statusId');

		self::assertSame('st-1', $statusId->invoke($this->listener, ['status' => ' st-1 ']));
		self::assertSame('st-2', $statusId->invoke($this->listener, ['status' => ['uuid' => 'st-2']]));
		self::assertSame('st-3', $statusId->invoke($this->listener, ['status' => ['@self' => ['id' => 'st-3']]]));
		self::assertSame('', $statusId->invoke($this->listener, ['status' => 7]));
		self::assertSame('', $statusId->invoke($this->listener, []));
	}//end testTheStatusIdIsReadFromEveryShape()
}//end class
