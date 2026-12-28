<?php

/**
 * Tests for EngineTaskKeyedGateway::tasksOnObject.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Task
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

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCA\OpenRegister\Contract\ObjectTaskReaderInterface;
use OCA\OpenRegister\Contract\ObjectTaskFields;
use OCA\OpenRegister\Contract\ObjectTaskRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The tasks on an object, through OpenRegister's published reader.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Task\EngineTaskGateway::class)]
#[CoversClass(\OCA\Dossiq\Service\Task\EngineTaskKeyedGateway::class)]
class EngineTaskKeyedGatewayTasksOnObjectTest extends TestCase {

	/**
	 * A gateway whose container answers the given reader (or throws).
	 *
	 * @param ObjectTaskReaderInterface|null $reader The reader; null makes the container throw.
	 *
	 * @return EngineTaskKeyedGateway
	 */
	private function gateway(?ObjectTaskReaderInterface $reader): EngineTaskKeyedGateway {
		$settings  = $this->getMockBuilder(className: SettingsService::class)->disableOriginalConstructor()->getMock();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($reader === null) {
			$container->method('get')->willThrowException(new RuntimeException(message: 'no reader'));
		} else {
			$container->method('get')->with(ObjectTaskReaderInterface::class)->willReturn($reader);
		}

		return new EngineTaskKeyedGateway(settings: $settings, container: $container, logger: new NullLogger());
	}//end gateway()

	/**
	 * Each task comes back as a plain row with its kind, due date, assignee, moments and the metadata its creator stored.
	 *
	 * @return void
	 */
	public function testEachTaskIsARowWithItsKindAndDueDate(): void {
		$reader = $this->createMock(originalClassName: ObjectTaskReaderInterface::class);
		$reader->expects($this->once())->method('tasksOnObject')->with('case-1')->willReturn(
			[
				self::record(fields: [
					'uuid' => 't-1',
					'title' => 'Welstand',
					'workflowStepId' => null,
					'state' => 'available',
					'isTerminal' => false,
					'assignee' => 'lars',
					'createdAt' => new DateTimeImmutable(datetime: '2026-11-01T09:00:00+00:00'),
					'kind' => 'advice',
					'dueAt' => new DateTimeImmutable(datetime: '2026-11-20T00:00:00+00:00'),
					'metadata' => ['legacyRef' => 'adviesAanvraag/row-1'],
				]),
				self::record(fields: [
					'uuid' => 't-2',
					'title' => 'Check',
					'workflowStepId' => null,
					'state' => 'completed',
					'isTerminal' => true,
					'outcome' => 'done',
					'decidedAt' => new DateTimeImmutable(datetime: '2026-11-10T12:00:00+00:00'),
				]),
			]
		);

		$this->assertSame(
			expected: [
				['uuid' => 't-1', 'title' => 'Welstand', 'kind' => 'advice', 'state' => 'available', 'isTerminal' => false, 'outcome' => null,
					'dueAt' => '2026-11-20', 'assignee' => 'lars', 'createdAt' => '2026-11-01T09:00:00+00:00', 'decidedAt' => '',
					'metadata' => ['legacyRef' => 'adviesAanvraag/row-1']],
				['uuid' => 't-2', 'title' => 'Check', 'kind' => null, 'state' => 'completed', 'isTerminal' => true, 'outcome' => 'done', 'dueAt' => '',
					'assignee' => null, 'createdAt' => '', 'decidedAt' => '2026-11-10T12:00:00+00:00', 'metadata' => []],
			],
			actual: $this->gateway(reader: $reader)->tasksOnObject(objectUuid: ' case-1 ')
		);
	}//end testEachTaskIsARowWithItsKindAndDueDate()

	/**
	 * A blank object, or a reader that cannot be reached, answers null: not asked.
	 *
	 * @return void
	 */
	public function testNotAskedIsNull(): void {
		$this->assertNull(actual: $this->gateway(reader: null)->tasksOnObject(objectUuid: 'case-1'));
		$this->assertNull(actual: $this->gateway(reader: null)->tasksOnObject(objectUuid: '  '));
	}//end testNotAskedIsNull()

	/**
	 * An OpenRegister whose task records carry no `kind` cannot tell one kind
	 * of work from another, so the listing answers null rather than rows.
	 *
	 * @return void
	 */
	public function testRecordsWithoutAKindAreNotAnAnswer(): void {
		$older = new \stdClass();
		$older->uuid = 't-1';
		$older->title = 'Welstand';
		$older->state = 'available';
		$older->isTerminal = false;
		$reader = $this->createMock(originalClassName: ObjectTaskReaderInterface::class);
		$reader->method('tasksOnObject')->willReturn([$older]);

		$this->assertNull(actual: $this->gateway(reader: $reader)->tasksOnObject(objectUuid: 'case-1'));
	}//end testRecordsWithoutAKindAreNotAnAnswer()

	/**
	 * A task record built the way OpenRegister builds one: from its fields.
	 *
	 * @param array<string, mixed> $fields The fields to set.
	 *
	 * @return ObjectTaskRecord The record.
	 */
	private static function record(array $fields): ObjectTaskRecord {
		$values = new ObjectTaskFields();
		foreach ($fields as $name => $value) {
			$values->$name = $value;
		}

		return new ObjectTaskRecord($values);
	}//end record()
}//end class
