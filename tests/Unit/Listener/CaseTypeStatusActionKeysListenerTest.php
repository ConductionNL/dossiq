<?php

/**
 * CaseTypeStatusActionKeysListener unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\StatusActionKeys::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
#[UsesClass(\OCA\Dossiq\Listener\CaseTypeSchema::class)]
class CaseTypeStatusActionKeysListenerTest extends TestCase {

	/**
	 * The case type schema id.
	 */
	private const SCHEMA = 'case-type-schema-id';

	/**
	 * A button entry.
	 */
	private const BUTTON = ['label' => 'Stuur de ontbrekende stukken', 'kind' => 'task', 'target' => 'aanvulling'];

	/**
	 * The listener over a resolver that answers these statuses, or throws.
	 *
	 * @param array<int, array<string, mixed>>|null $statuses The statuses; null makes the read fail.
	 * @param LoggerInterface|null                  $logger   The logger.
	 *
	 * @return CaseTypeStatusActionKeysListener
	 */
	private function listener(?array $statuses, ?LoggerInterface $logger = null): CaseTypeStatusActionKeysListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'case_type_schema' => self::SCHEMA,
				default => '',
			}
		);

		$resolver = $this->createMock(originalClassName: CaseTypeResolverInterface::class);
		if ($statuses === null) {
			$resolver->method('statusTypesFor')->willThrowException(new RuntimeException('store down'));
		} else {
			$resolver->method('statusTypesFor')->willReturnCallback(
				static fn (string $caseTypeId): array => match ($caseTypeId) {
					'ct-1' => $statuses,
					default => [],
				}
			);
		}

		return new CaseTypeStatusActionKeysListener(
			settingsService: $settings,
			resolver: $resolver,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A saved object.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param string               $schema  The schema id.
	 * @param string               $uuid    The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::SCHEMA, string $uuid = 'ct-1'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid($uuid);

		return $entity;
	}//end entity()

	/**
	 * The statuses of the case type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statuses(): array {
		return [
			['id' => 'st-ontvangen', 'name' => 'Ontvangen', 'role' => 'intake', 'order' => 1],
			['id' => 'st-behandeling', 'name' => 'In behandeling', 'role' => 'in-progress', 'order' => 2],
		];
	}//end statuses()

	/**
	 * An update that names a status by role saves the uuid key beside it, next to what the save already modified.
	 *
	 * @return void
	 */
	public function testAnUpdateGetsTheUuidKey(): void {
		$payload = ['title' => 'Omgevingsvergunning', 'portalStatusActions' => ['in-progress' => self::BUTTON]];
		$event = new ObjectUpdatingEvent($this->entity(payload: $payload));
		$event->setModifiedData(['isDraft' => false]);

		$this->listener(statuses: $this->statuses())->handle($event);

		$this->assertSame(
			expected: ['isDraft' => false, 'portalStatusActions' => ['in-progress' => self::BUTTON, 'st-behandeling' => self::BUTTON]],
			actual: $event->getModifiedData()
		);
	}//end testAnUpdateGetsTheUuidKey()

	/**
	 * The actions an earlier listener put into the save are the ones keyed.
	 *
	 * @return void
	 */
	public function testTheModifiedActionsAreKeyed(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['portalStatusActions' => []]));
		$event->setModifiedData(['portalStatusActions' => ['Ontvangen' => self::BUTTON]]);

		$this->listener(statuses: $this->statuses())->handle($event);

		$keyed = $event->getModifiedData()['portalStatusActions'];
		$this->assertSame(expected: ['Ontvangen' => self::BUTTON, 'st-ontvangen' => self::BUTTON], actual: $keyed);
	}//end testTheModifiedActionsAreKeyed()

	/**
	 * A save that needs no key, another schema, or no actions is left as it is.
	 *
	 * @return void
	 */
	public function testNothingToKeyLeavesTheSaveAlone(): void {
		$listener = $this->listener(statuses: $this->statuses());

		$keyed = new ObjectUpdatingEvent($this->entity(payload: ['portalStatusActions' => ['st-behandeling' => self::BUTTON]]));
		$listener->handle($keyed);
		$this->assertSame(expected: [], actual: $keyed->getModifiedData());

		$case = new ObjectUpdatingEvent($this->entity(payload: ['portalStatusActions' => ['in-progress' => self::BUTTON]], schema: 'case-schema-id'));
		$listener->handle($case);
		$this->assertSame(expected: [], actual: $case->getModifiedData());

		$none = new ObjectUpdatingEvent($this->entity(payload: ['title' => 'Melding']));
		$listener->handle($none);
		$this->assertSame(expected: [], actual: $none->getModifiedData());
	}//end testNothingToKeyLeavesTheSaveAlone()

	/**
	 * Statuses that cannot be read leave the save as written, and say so.
	 *
	 * @return void
	 */
	public function testUnreadableStatusesLeaveTheSaveAsWritten(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$event = new ObjectUpdatingEvent($this->entity(payload: ['portalStatusActions' => ['in-progress' => self::BUTTON]]));

		$this->listener(statuses: null, logger: $logger)->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testUnreadableStatusesLeaveTheSaveAsWritten()
}//end class
