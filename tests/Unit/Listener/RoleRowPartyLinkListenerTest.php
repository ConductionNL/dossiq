<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\RoleRowPartyLinkListener;
use OCA\Dossiq\Service\People\RoleRowPartyLink;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Role rows created or changed reach the party linker; nothing else does, and nothing throws.
 *
 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
 */
class RoleRowPartyLinkListenerTest extends TestCase {

	/**
	 * The linker.
	 *
	 * @var RoleRowPartyLink&MockObject
	 */
	private RoleRowPartyLink&MockObject $linker;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->linker = $this->createMock(originalClassName: RoleRowPartyLink::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The listener with role schema id 12.
	 *
	 * @return RoleRowPartyLinkListener The listener.
	 */
	private function listener(): RoleRowPartyLinkListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'role_schema' ? '12' : '')
		);

		return new RoleRowPartyLinkListener(linker: $this->linker, settingsService: $settings, logger: $this->logger);
	}//end listener()

	/**
	 * An object of a schema.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return ObjectEntity The object.
	 */
	private function entity(string $schema): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('55555555-5555-4555-8555-555555555555');
		$entity->setSchema($schema);
		$entity->setObject(['case' => 'case-1', 'participant' => 'party-1', 'roleType' => 'type-1']);

		return $entity;
	}//end entity()

	/**
	 * A created role row and an updated one are both handed to the linker with their fields.
	 *
	 * @return void
	 */
	public function testHandsCreatedAndUpdatedRoleRowsToTheLinker(): void {
		$seen = [];
		$this->linker->expects(self::exactly(2))->method('link')->willReturnCallback(
			static function (array $role) use (&$seen): bool {
				$seen[] = [$role['case'] ?? null, $role['participant'] ?? null, $role['roleType'] ?? null];
				return true;
			}
		);

		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity(schema: '12')));
		$listener->handle(new ObjectUpdatedEvent($this->entity(schema: '12'), $this->entity(schema: '12')));

		self::assertSame([['case-1', 'party-1', 'type-1'], ['case-1', 'party-1', 'type-1']], $seen);
	}//end testHandsCreatedAndUpdatedRoleRowsToTheLinker()

	/**
	 * Rows of other schemas, and deletes, never reach the linker.
	 *
	 * @return void
	 */
	public function testIgnoresOtherSchemasAndDeletes(): void {
		$this->linker->expects(self::never())->method('link');

		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity(schema: '13')));
		$listener->handle(new ObjectDeletedEvent($this->entity(schema: '12')));
	}//end testIgnoresOtherSchemasAndDeletes()

	/**
	 * A linker that throws is logged, never rethrown: the row's save must not fail.
	 *
	 * @return void
	 */
	public function testSwallowsAndLogsAFailingLinker(): void {
		$this->linker->method('link')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('boom'));

		$this->listener()->handle(new ObjectCreatedEvent($this->entity(schema: '12')));
	}//end testSwallowsAndLogsAFailingLinker()
}//end class
