<?php

/**
 * Unit tests for CaseRecordGrantsListener.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\BackgroundJob\CaseRecordGrantsJob;
use OCA\Dossiq\Listener\CaseRecordGrantsListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A private record that comes to name a case queues one reconcile of that case.
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-record-written-outside-dossiqs-writers-is-shared-too-req-cra-013
 */
class CaseRecordGrantsListenerTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobList;

	/**
	 * The listener under test.
	 *
	 * @var CaseRecordGrantsListener
	 */
	private CaseRecordGrantsListener $listener;

	/**
	 * Wire the listener: schema 210 is private, schema 50 is not.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$schemas = new class {
			/**
			 * The schema with the given id.
			 *
			 * @param string $id The schema id.
			 *
			 * @return object A schema answering getAuthorization().
			 */
			public function find(string $id): object {
				$scope = 'organisation';
				if ($id === '210') {
					$scope = 'private';
				}

				return new class($scope) {
					/**
					 * Constructor.
					 *
					 * @param string $scope The declared scope.
					 */
					public function __construct(private readonly string $scope) {
					}

					/**
					 * The authorization block.
					 *
					 * @return array<string, mixed>
					 */
					public function getAuthorization(): array {
						return ['scope' => $this->scope, 'read' => ['dossiq-medewerkers']];
					}
				};
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($schemas);
		$this->jobList = $this->createMock(originalClassName: IJobList::class);
		$this->listener = new CaseRecordGrantsListener(
			jobList: $this->jobList,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * An object of the given schema with the given data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema($schema);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * A created private record naming its case in caseRef queues that case.
	 *
	 * @return void
	 */
	public function testACreatedPrivateRecordQueuesItsCase(): void {
		$this->jobList->method('has')->willReturn(false);
		$this->jobList->expects($this->once())->method('add')->with(CaseRecordGrantsJob::class, ['caseId' => 'case-1']);

		$this->listener->handle(event: new ObjectCreatedEvent($this->entity(schema: '210', data: ['caseRef' => 'case-1'])));
	}//end testACreatedPrivateRecordQueuesItsCase()

	/**
	 * A record of a schema that is not private queues nothing.
	 *
	 * @return void
	 */
	public function testARecordOfAnOpenSchemaQueuesNothing(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->listener->handle(event: new ObjectCreatedEvent($this->entity(schema: '50', data: ['case' => 'case-1'])));
	}//end testARecordOfAnOpenSchemaQueuesNothing()

	/**
	 * A private record without a case queues nothing.
	 *
	 * @return void
	 */
	public function testARecordWithoutACaseQueuesNothing(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->listener->handle(event: new ObjectCreatedEvent($this->entity(schema: '210', data: ['documentRef' => 'doc-1'])));
	}//end testARecordWithoutACaseQueuesNothing()

	/**
	 * An update that fills in the case (how an example set writes references) queues it.
	 *
	 * @return void
	 */
	public function testAnUpdateThatFillsInTheCaseQueuesIt(): void {
		$this->jobList->method('has')->willReturn(false);
		$this->jobList->expects($this->once())->method('add')->with(CaseRecordGrantsJob::class, ['caseId' => 'case-2']);

		$this->listener->handle(
			event: new ObjectUpdatedEvent(
				newObject: $this->entity(schema: '210', data: ['case' => 'case-2']),
				oldObject: $this->entity(schema: '210', data: ['case' => null])
			)
		);
	}//end testAnUpdateThatFillsInTheCaseQueuesIt()

	/**
	 * An update of a record that already named its case queues it too: an example
	 * set's install reaches dossiq as such updates.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsTheCaseQueuesIt(): void {
		$this->jobList->method('has')->willReturn(false);
		$this->jobList->expects($this->once())->method('add')->with(CaseRecordGrantsJob::class, ['caseId' => 'case-3']);

		$this->listener->handle(
			event: new ObjectUpdatedEvent(
				newObject: $this->entity(schema: '210', data: ['caseRef' => 'case-3', 'classification' => 'openbaar']),
				oldObject: $this->entity(schema: '210', data: ['caseRef' => 'case-3', 'classification' => 'niet_openbaar'])
			)
		);
	}//end testAnUpdateThatKeepsTheCaseQueuesIt()

	/**
	 * A case already queued is not queued twice.
	 *
	 * @return void
	 */
	public function testACaseAlreadyQueuedIsNotQueuedAgain(): void {
		$this->jobList->method('has')->willReturn(true);
		$this->jobList->expects($this->never())->method('add');

		$this->listener->handle(event: new ObjectCreatedEvent($this->entity(schema: '210', data: ['caseRef' => 'case-1'])));
	}//end testACaseAlreadyQueuedIsNotQueuedAgain()
}//end class
