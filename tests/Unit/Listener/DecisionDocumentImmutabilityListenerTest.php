<?php

/**
 * DecisionDocumentImmutabilityListener Unit Tests
 *
 * REQ-BES-008: a beschikking at `signed` or later is frozen. These tests
 * exercise the guard at the persistence boundary rather than the service
 * method behind the PATCH route, because the defect being closed was that
 * the route was the only door the rule covered.
 *
 * Every reject assertion is paired with an accept assertion on the same
 * mechanism, so a listener that rejected unconditionally (or one that never
 * ran) would fail the suite instead of passing it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\DecisionDocumentImmutabilityListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\StateMachineService;
use OCA\Dossiq\Service\Support\DeclaredLifecycleMoves;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Listener\DecisionDocumentImmutabilityListener
 *
 * @uses \OCA\Dossiq\Service\StateMachineService
 * @uses \OCA\Dossiq\Listener\Support\SchemaMembership
 */
class DecisionDocumentImmutabilityListenerTest extends TestCase {
	/**
	 * Schema id the listener is configured to recognise.
	 */
	private const SCHEMA = 'beschikking-schema-id';

	/**
	 * The listener under test.
	 *
	 * @var DecisionDocumentImmutabilityListener
	 */
	private DecisionDocumentImmutabilityListener $listener;

	/**
	 * Set up the listener with the REAL StateMachineService, so the test
	 * exercises the actual REQ-BES-008 rule and not a mock of it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return $key === 'beschikking_schema' ? self::SCHEMA : $default;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		$this->listener = new DecisionDocumentImmutabilityListener(
			settingsService: $settingsService,
			stateMachine: new StateMachineService(settingsService: $this->createMock(originalClassName: SettingsService::class), logger: $logger, moves: $this->createMock(originalClassName: DeclaredLifecycleMoves::class)),
			logger: $logger,
		);
	}//end setUp()

	/**
	 * Build a beschikking entity.
	 *
	 * @param array<string, mixed> $payload Beschikking fields.
	 * @param string $schemaId Schema id (`@self.schema`).
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schemaId = self::SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schemaId);
		$entity->setUuid('33333333-3333-3333-3333-333333333333');

		return $entity;
	}//end entity()

	/**
	 * Build a beschikking entity carrying OpenRegister's deletion metadata,
	 * the shape `DeleteObject` stamps on a row before saving a soft delete.
	 *
	 * @param array<string, mixed> $payload Beschikking fields.
	 *
	 * @return ObjectEntity
	 */
	private function deletedEntity(array $payload): ObjectEntity {
		$entity = $this->entity($payload);
		$entity->setDeleted(
			[
				'deletedBy' => 'admin',
				'deletedAt' => '2026-09-10T12:00:00+00:00',
				'objectId' => '33333333-3333-3333-3333-333333333333',
			]
		);

		return $entity;
	}//end deletedEntity()

	/**
	 * Build an entity whose payload cannot be read.
	 *
	 * `ObjectUpdatingEvent::getNewObject()` is non-nullable on the real class,
	 * so the only way the listener sees no incoming payload is a serialisation
	 * that throws. That is the case being pinned here.
	 *
	 * @return ObjectEntity
	 */
	private function unreadableEntity(): ObjectEntity {
		return new class extends ObjectEntity {
			/**
			 * Refuse to serialise.
			 *
			 * @return array<string, mixed>
			 *
			 * @throws RuntimeException Always.
			 */
			public function jsonSerialize(): array {
				throw new RuntimeException('payload unavailable');
			}//end jsonSerialize()
		};
	}//end unreadableEntity()

	/**
	 * A content edit on a draft is allowed through: the positive control for
	 * every reject case below.
	 *
	 * @return void
	 */
	public function testContentEditOnADraftIsAllowed(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'draft', 'rationale' => 'herzien']),
			$this->entity(['currentStatus' => 'draft', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertFalse(
			$event->isPropagationStopped(),
			'A draft beschikking must stay editable'
		);
		$this->assertSame([], $event->getErrors());
	}//end testContentEditOnADraftIsAllowed()

	/**
	 * A content edit on a signed beschikking is rejected BEFORE the row is
	 * written (stopPropagation on the pre-persist event).
	 *
	 * @return void
	 */
	public function testContentEditAfterSigningIsRejected(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'signed', 'rationale' => 'herzien']),
			$this->entity(['currentStatus' => 'signed', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertTrue(
			$event->isPropagationStopped(),
			'A signed beschikking must refuse a content edit pre-persist'
		);
		$this->assertSame('beschikking.immutable', $event->getErrors()['code'] ?? null);
		$this->assertStringContainsString(
			'wijzigingsbeschikking',
			(string)($event->getErrors()['message'] ?? ''),
			'REQ-BES-008 requires the refusal to name the way forward'
		);
	}//end testContentEditAfterSigningIsRejected()

	/**
	 * The STORED state decides, not the incoming payload: claiming `draft`
	 * in the same request that rewrites the motivation must not unlock a
	 * beschikking that is `sent`. Without this the guard is bypassable by
	 * anyone who can write the status field.
	 *
	 * @return void
	 */
	public function testPayloadCannotClaimDraftToBypassTheGuard(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'draft', 'rationale' => 'herzien']),
			$this->entity(['currentStatus' => 'sent', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertTrue(
			$event->isPropagationStopped(),
			'The guard must read the stored status, not the incoming payload'
		);
	}//end testPayloadCannotClaimDraftToBypassTheGuard()

	/**
	 * Process events stay allowed after signing. A beschikking that could
	 * not record its own delivery would be unusable, so a guard that
	 * refused every write would be as wrong as one that refused none.
	 *
	 * @return void
	 */
	public function testProcessEventsStayAllowedAfterSigning(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(
				[
					'currentStatus' => 'sent',
					'rationale' => 'origineel',
					'dispatch' => ['notificationChannel' => 'berichtenbox-mijnoverheid'],
				]
			),
			$this->entity(['currentStatus' => 'sent', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertFalse(
			$event->isPropagationStopped(),
			'Recording a dispatch on a sent beschikking must be allowed'
		);
	}//end testProcessEventsStayAllowedAfterSigning()

	/**
	 * A correction writes its forward pointer on the signed beschikking it
	 * replaces: the one field the freeze lets a successor write (REQ-BES-012).
	 *
	 * @return void
	 */
	public function testTheSuccessorPointerMayBeWrittenOnceAfterSigning(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'sent', 'rationale' => 'origineel', 'supersededBy' => 'besch-2']),
			$this->entity(['currentStatus' => 'sent', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped(), 'Naming the successor must be allowed on a sent beschikking');
	}//end testTheSuccessorPointerMayBeWrittenOnceAfterSigning()

	/**
	 * A replaced beschikking cannot be re-pointed or cleared: the chain is linear.
	 *
	 * @return void
	 */
	public function testTheSuccessorPointerCannotBeRewritten(): void {
		$repoint = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'sent', 'supersededBy' => 'besch-3']),
			$this->entity(['currentStatus' => 'sent', 'supersededBy' => 'besch-2'])
		);
		$clear = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'sent', 'supersededBy' => null]),
			$this->entity(['currentStatus' => 'sent', 'supersededBy' => 'besch-2'])
		);

		$this->listener->handle($repoint);
		$this->listener->handle($clear);

		$this->assertTrue($repoint->isPropagationStopped(), 'A second successor must be refused');
		$this->assertTrue($clear->isPropagationStopped(), 'Clearing the successor must be refused');
	}//end testTheSuccessorPointerCannotBeRewritten()

	/**
	 * The number a bezwaar cites cannot change after signing.
	 *
	 * @return void
	 */
	public function testTheNumberIsFrozenAfterSigning(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'signed', 'reference' => 'B-2026-000999']),
			$this->entity(['currentStatus' => 'signed', 'reference' => 'B-2026-000123'])
		);

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped(), 'A signed beschikking keeps its number');
	}//end testTheNumberIsFrozenAfterSigning()

	/**
	 * Repeating a stored value changes nothing. The generic object API sends
	 * the whole object on every write, so a presence-only check would refuse
	 * every legitimate process event.
	 *
	 * @return void
	 */
	public function testUnchangedContentFieldsAreNotTreatedAsAnEdit(): void {
		$payload = [
			'currentStatus' => 'archived',
			'rationale' => 'origineel',
			'feeAmount' => 4000,
		];

		$event = new ObjectUpdatingEvent($this->entity($payload), $this->entity($payload));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testUnchangedContentFieldsAreNotTreatedAsAnEdit()

	/**
	 * Deleting a signed beschikking is rejected too. An immutability rule
	 * that only covers UPDATE is bypassable by delete-and-recreate.
	 *
	 * @return void
	 */
	public function testDeleteOfAnArchivedBeschikkingIsRejected(): void {
		$event = new ObjectDeletingEvent($this->entity(['currentStatus' => 'archived']));

		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('beschikking.immutable', $event->getErrors()['code'] ?? null);
	}//end testDeleteOfAnArchivedBeschikkingIsRejected()

	/**
	 * Deleting a draft is allowed: the paired accept for the delete guard.
	 *
	 * @return void
	 */
	public function testDeleteOfADraftIsAllowed(): void {
		$event = new ObjectDeletingEvent($this->entity(['currentStatus' => 'draft']));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testDeleteOfADraftIsAllowed()

	/**
	 * The ordinary DELETE is a soft delete, and a soft delete is persisted as
	 * an UPDATE that stamps the deletion metadata on the row. It moves no
	 * content field at all, so a guard that only diffed content let a signed
	 * besluit be deleted through the door every caller actually uses.
	 *
	 * @return void
	 */
	public function testSoftDeleteOfASignedBeschikkingIsRejected(): void {
		$stored = $this->entity(['currentStatus' => 'signed', 'rationale' => 'origineel']);

		$event = new ObjectUpdatingEvent(
			$this->deletedEntity(['currentStatus' => 'signed', 'rationale' => 'origineel']),
			$stored
		);

		$this->listener->handle($event);

		$this->assertTrue(
			$event->isPropagationStopped(),
			'A soft delete arrives as an update and must still be refused on a signed beschikking'
		);
		$this->assertSame('beschikking.immutable', $event->getErrors()['code'] ?? null);
	}//end testSoftDeleteOfASignedBeschikkingIsRejected()

	/**
	 * The paired accept: a draft may still be soft-deleted. A guard that
	 * refused every deletion marker would be as wrong as one that refused
	 * none.
	 *
	 * @return void
	 */
	public function testSoftDeleteOfADraftIsAllowed(): void {
		$event = new ObjectUpdatingEvent(
			$this->deletedEntity(['currentStatus' => 'draft', 'rationale' => 'origineel']),
			$this->entity(['currentStatus' => 'draft', 'rationale' => 'origineel'])
		);

		$this->listener->handle($event);

		$this->assertFalse(
			$event->isPropagationStopped(),
			'A draft beschikking must stay deletable'
		);
	}//end testSoftDeleteOfADraftIsAllowed()

	/**
	 * A row that was already deleted is not being deleted again. Without
	 * this the listener would refuse a restore or a housekeeping write on an
	 * already soft-deleted archived beschikking.
	 *
	 * @return void
	 */
	public function testAnAlreadyDeletedRowIsNotTreatedAsANewDelete(): void {
		$payload = ['currentStatus' => 'archived', 'rationale' => 'origineel'];

		$event = new ObjectUpdatingEvent($this->deletedEntity($payload), $this->deletedEntity($payload));

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testAnAlreadyDeletedRowIsNotTreatedAsANewDelete()

	/**
	 * The guard fails CLOSED on a missing incoming payload. An update event
	 * whose new object cannot be read tells us nothing about what is being
	 * written, and "we could not look" must not be the way past REQ-BES-008.
	 *
	 * @return void
	 */
	public function testAnUnreadableIncomingPayloadIsRefusedOnAFrozenBeschikking(): void {
		$event = new ObjectUpdatingEvent(
			$this->unreadableEntity(),
			$this->entity(['currentStatus' => 'sent'])
		);

		$this->listener->handle($event);

		$this->assertTrue(
			$event->isPropagationStopped(),
			'A frozen beschikking must refuse a write it cannot inspect'
		);
		$this->assertSame('beschikking.immutable', $event->getErrors()['code'] ?? null);
	}//end testAnUnreadableIncomingPayloadIsRefusedOnAFrozenBeschikking()

	/**
	 * The paired accept for the fail-closed branch: the same unreadable
	 * payload over a draft is allowed, so the branch is not a blanket refusal.
	 *
	 * @return void
	 */
	public function testAnUnreadableIncomingPayloadIsAllowedOnADraft(): void {
		$event = new ObjectUpdatingEvent(
			$this->unreadableEntity(),
			$this->entity(['currentStatus' => 'draft'])
		);

		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testAnUnreadableIncomingPayloadIsAllowedOnADraft()

	/**
	 * Objects of another schema are untouched. The listener must not freeze
	 * unrelated registers just because they carry a `currentStatus` field.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsIgnored(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['currentStatus' => 'signed', 'rationale' => 'herzien'], 'some-other-schema'),
			$this->entity(['currentStatus' => 'signed', 'rationale' => 'origineel'], 'some-other-schema')
		);

		$this->listener->handle($event);

		$this->assertFalse(
			$event->isPropagationStopped(),
			'Only the beschikking schema is frozen by this listener'
		);
	}//end testAnotherSchemaIsIgnored()
}//end class
