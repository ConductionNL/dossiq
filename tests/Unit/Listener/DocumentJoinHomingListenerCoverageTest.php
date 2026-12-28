<?php

/**
 * DocumentJoinHomingListener edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentRecordStoreInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\DocumentJoinHomingListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers what DocumentJoinHomingListenerTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Listener\DocumentJoinHomingListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\EventObjectPayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class DocumentJoinHomingListenerCoverageTest extends TestCase {

	/**
	 * The homing.
	 *
	 * @var DocumentJoinHomingInterface&MockObject
	 */
	private DocumentJoinHomingInterface&MockObject $homing;

	/**
	 * The record store.
	 *
	 * @var DocumentRecordStoreInterface&MockObject
	 */
	private DocumentRecordStoreInterface&MockObject $store;

	/**
	 * The listener under test.
	 *
	 * @var DocumentJoinHomingListener
	 */
	private DocumentJoinHomingListener $listener;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->homing = $this->createMock(originalClassName: DocumentJoinHomingInterface::class);
		$this->store = $this->createMock(originalClassName: DocumentRecordStoreInterface::class);
		$resolver = $this->createMock(originalClassName: ObjectSchemaSlugResolverInterface::class);
		$resolver->method('resolveFromPayload')->willReturnCallback(
			static fn (array $payload): string => (string)($payload['@self']['schema'] ?? '')
		);
		$this->listener = new DocumentJoinHomingListener(homing: $this->homing, slugResolver: $resolver, store: $this->store);
	}//end setUp()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$this->homing->expects($this->never())->method('home');

		$this->listener->handle(event: new Event());
	}//end testAnotherEventIsIgnored()

	/**
	 * A record that gains a file but carries no id is not homed, and its joins are not read.
	 *
	 * @return void
	 */
	public function testARecordWithoutAnIdIsNotHomed(): void {
		$after = $this->createMock(originalClassName: ObjectEntity::class);
		$after->method('jsonSerialize')->willReturn(['@self' => ['schema' => 'informatieobject'], 'fileId' => 12]);
		$before = $this->createMock(originalClassName: ObjectEntity::class);
		$before->method('jsonSerialize')->willReturn(['@self' => ['schema' => 'informatieobject'], 'fileId' => 0]);
		$this->store->expects($this->never())->method('joinsFor');
		$this->homing->expects($this->never())->method('home');

		$this->listener->handle(event: new ObjectUpdatedEvent($after, $before));
	}//end testARecordWithoutAnIdIsNotHomed()
}//end class
