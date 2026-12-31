<?php

/**
 * TermSaveMovesCaseDeadlineListener unit tests.
 *
 * Inside a system operation (an example set install) OpenRegister withholds
 * the after-save events, so a statutory term moves its case before it is
 * stored. Outside one the listener leaves the work to the after-save listener.
 * Each test runs in its own process, so whether OpenRegister's context class
 * exists is decided per test.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar;
use OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SystemOperation;
use OCA\Dossiq\Service\Term\CaseDeadlineMirror;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Listener\TermSaveMovesCaseDeadlineListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseTermListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SystemOperation::class)]
class TermSaveMovesCaseDeadlineListenerTest extends TestCase {
	/**
	 * A term instance (schema 17) or another object, as it is being saved.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('instance-1');
		$entity->setSchema($schema);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * The listener over this mirror.
	 *
	 * @param CaseDeadlineMirror $mirror The mirror.
	 *
	 * @return TermSaveMovesCaseDeadlineListener
	 */
	private function listener(CaseDeadlineMirror $mirror): TermSaveMovesCaseDeadlineListener {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'termijn_instance_schema' ? '17' : '')
		);

		return new TermSaveMovesCaseDeadlineListener(settingsService: $settings, mirror: $mirror, systemOperation: new SystemOperation());
	}//end listener()

	/**
	 * OpenRegister's system operation, as a stand-in with the two calls dossiq makes.
	 *
	 * @return void
	 */
	private static function defineSystemOperationContext(): void {
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static bool $active = false;'
			. 'public static function isActive(): bool { return self::$active; }'
			. 'public static function run(callable $write): mixed {'
			. 'self::$active = true; try { return $write(); } finally { self::$active = false; } } }'
		);
	}//end defineSystemOperationContext()

	/**
	 * Inside a system operation a created or updated term is followed from the save, with what earlier listeners changed.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testInsideASystemOperationATermBeingSavedIsFollowed(): void {
		self::defineSystemOperationContext();
		$data = ['case' => 'case-1', 'kind' => 'statutory', 'endDateCurrent' => '2026-12-16'];
		$mirror = $this->createMock(CaseDeadlineMirror::class);
		$mirror->expects($this->exactly(2))->method('followIncoming')->willReturnCallback(
			function (array $instance, string $uuid): bool {
				$this->assertSame('instance-1', $uuid);
				$this->assertSame('case-1', $instance['case']);
				return true;
			}
		);
		$listener = $this->listener(mirror: $mirror);

		$creating = new ObjectCreatingEvent($this->entity(schema: '17', data: $data));
		$updating = new ObjectUpdatingEvent($this->entity(schema: '17', data: $data));
		$updating->setModifiedData(['endDateCurrent' => '2026-12-20']);
		\OCA\OpenRegister\Service\SystemOperationContext::run(
			static function () use ($listener, $creating, $updating): void {
				$listener->handle($creating);
				$listener->handle($updating);
			}
		);
	}//end testInsideASystemOperationATermBeingSavedIsFollowed()

	/**
	 * What an earlier listener changed in the save is what the case follows.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheModifiedDataOfTheSaveCounts(): void {
		self::defineSystemOperationContext();
		$mirror = $this->createMock(CaseDeadlineMirror::class);
		$mirror->expects($this->once())->method('followIncoming')
			->with($this->callback(static fn (array $instance): bool => $instance['endDateCurrent'] === '2026-12-20'), 'instance-1')
			->willReturn(true);
		$listener = $this->listener(mirror: $mirror);
		$updating = new ObjectUpdatingEvent($this->entity(schema: '17', data: ['case' => 'case-1', 'endDateCurrent' => '2026-12-16']));
		$updating->setModifiedData(['endDateCurrent' => '2026-12-20']);

		\OCA\OpenRegister\Service\SystemOperationContext::run(static fn () => $listener->handle($updating));
	}//end testTheModifiedDataOfTheSaveCounts()

	/**
	 * Outside a system operation, and for another schema, nothing is followed here.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testOutsideASystemOperationOrForAnotherObjectNothingIsFollowed(): void {
		$mirror = $this->createMock(CaseDeadlineMirror::class);
		$mirror->expects($this->never())->method('followIncoming');
		$listener = $this->listener(mirror: $mirror);
		$term = ['case' => 'case-1', 'endDateCurrent' => '2026-12-16'];

		// No OpenRegister context at all.
		$listener->handle(new ObjectCreatingEvent($this->entity(schema: '17', data: $term)));

		self::defineSystemOperationContext();
		// OpenRegister there, but no system operation running: the after-save listener does the work.
		$listener->handle(new ObjectCreatingEvent($this->entity(schema: '17', data: $term)));
		// A system operation saving a case, not a term.
		\OCA\OpenRegister\Service\SystemOperationContext::run(
			fn () => $listener->handle(new ObjectCreatingEvent($this->entity(schema: '9', data: $term)))
		);
	}//end testOutsideASystemOperationOrForAnotherObjectNothingIsFollowed()

	/**
	 * The listener is registered for both before-save events, after every other listener on the save.
	 *
	 * @return void
	 */
	public function testItIsRegisteredOnBothBeforeSaveEventsLast(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$registered): void {
				if ($listener === TermSaveMovesCaseDeadlineListener::class) {
					$registered[] = [$event, $priority];
				}
			}
		);

		(new CaseTermListenerRegistrar())->register(context: $context);

		self::assertSame(
			[[ObjectCreatingEvent::class, CaseTermListenerRegistrar::TERM_FOLLOW_PRIORITY], [ObjectUpdatingEvent::class, CaseTermListenerRegistrar::TERM_FOLLOW_PRIORITY]],
			$registered
		);
	}//end testItIsRegisteredOnBothBeforeSaveEventsLast()
}//end class
