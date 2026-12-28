<?php

/**
 * CasePlannedEndListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/friendly-case-create-form/spec.md#requirement-req-fcf-012-a-new-case-plans-to-end-on-its-deadline
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CasePlannedEndListener;
use OCA\Dossiq\Listener\Registrar\CaseTypeListenerRegistrar;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\CasePlannedEndListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class CasePlannedEndListenerTest extends TestCase {

	/**
	 * The listener over a settings stub that names the case schema.
	 *
	 * @return CasePlannedEndListener The listener.
	 */
	private function listener(): CasePlannedEndListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap([['case_schema', '', 'case-schema-id']]);

		return new CasePlannedEndListener(
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			settings: $settings
		);
	}//end listener()

	/**
	 * An object of a schema about to be created, with what earlier listeners put in the save.
	 *
	 * @param array<string, mixed> $payload  Its fields.
	 * @param array<string, mixed> $modified What earlier listeners on the save wrote.
	 * @param string               $schemaId Its schema.
	 *
	 * @return ObjectCreatingEvent The event, after the listener ran.
	 */
	private function create(array $payload, array $modified = [], string $schemaId = 'case-schema-id'): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('case-1');

		$event = new ObjectCreatingEvent($entity);
		$event->setModifiedData($modified);
		$this->listener()->handle($event);

		return $event;
	}//end create()

	/**
	 * A Woo request filed without a planned end plans to end on its 28-day deadline.
	 *
	 * @return void
	 */
	public function testANewCasePlansToEndOnItsDeadline(): void {
		$event = $this->create(payload: ['caseType' => 'woo-verzoek', 'startDate' => '2026-12-08', 'deadline' => '2027-01-05']);

		$this->assertSame(expected: '2027-01-05', actual: $event->getModifiedData()['plannedEndDate']);
	}//end testANewCasePlansToEndOnItsDeadline()

	/**
	 * The form sends an empty string for a date left blank; that is no planned end either.
	 *
	 * @return void
	 */
	public function testAnEmptyStringIsNoPlannedEnd(): void {
		$event = $this->create(payload: ['plannedEndDate' => '', 'deadline' => '2027-01-05']);

		$this->assertSame(expected: '2027-01-05', actual: $event->getModifiedData()['plannedEndDate']);
	}//end testAnEmptyStringIsNoPlannedEnd()

	/**
	 * A deadline an earlier listener wrote into the save (a statutory term's end) is the one planned on, as a date.
	 *
	 * @return void
	 */
	public function testTheDeadlineTheSaveWillStoreIsUsed(): void {
		$event = $this->create(
			payload: ['deadline' => '2027-01-05'],
			modified: ['deadline' => '2027-01-12T00:00:00+01:00']
		);

		$this->assertSame(expected: '2027-01-12', actual: $event->getModifiedData()['plannedEndDate']);
		$this->assertSame(expected: '2027-01-12T00:00:00+01:00', actual: $event->getModifiedData()['deadline']);
	}//end testTheDeadlineTheSaveWillStoreIsUsed()

	/**
	 * A planned end the person typed is kept.
	 *
	 * @return void
	 */
	public function testATypedPlannedEndIsKept(): void {
		$event = $this->create(payload: ['plannedEndDate' => '2026-12-20', 'deadline' => '2027-01-05']);

		$this->assertArrayNotHasKey(key: 'plannedEndDate', array: $event->getModifiedData());
	}//end testATypedPlannedEndIsKept()

	/**
	 * A case type without a term gives no deadline, and the planned end stays empty.
	 *
	 * @return void
	 */
	public function testNoDeadlineLeavesItEmpty(): void {
		$event = $this->create(payload: ['caseType' => 'los', 'deadline' => null]);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testNoDeadlineLeavesItEmpty()

	/**
	 * Another schema's object is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = $this->create(payload: ['deadline' => '2027-01-05'], schemaId: 'task-schema-id');

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * An update never fills it in: an empty planned end on a stored case is someone's choice.
	 *
	 * @return void
	 */
	public function testAnUpdateIsLeftAlone(): void {
		$old = new ObjectEntity();
		$old->setObject(['deadline' => '2027-01-05']);
		$old->setSchema('case-schema-id');
		$new = new ObjectEntity();
		$new->setObject(['deadline' => '2027-01-05', 'plannedEndDate' => null]);
		$new->setSchema('case-schema-id');

		$event = new ObjectUpdatingEvent($new, $old);
		$this->listener()->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnUpdateIsLeftAlone()

	/**
	 * It runs after the statutory term's deadline and before the term note that reads the planned end.
	 *
	 * @return void
	 */
	public function testItRunsBetweenTheTermDeadlineAndTheTermNote(): void {
		$this->assertLessThan(expected: CaseTypeListenerRegistrar::TERM_DEADLINE_PRIORITY, actual: CaseTypeListenerRegistrar::PLANNED_END_PRIORITY);
		$this->assertGreaterThan(expected: CaseTypeListenerRegistrar::TERM_NOTE_PRIORITY, actual: CaseTypeListenerRegistrar::PLANNED_END_PRIORITY);
	}//end testItRunsBetweenTheTermDeadlineAndTheTermNote()
}//end class
