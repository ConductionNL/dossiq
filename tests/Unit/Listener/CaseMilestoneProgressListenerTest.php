<?php

/**
 * Tests for CaseMilestoneProgressListener: a milestone record saved or
 * deleted rewrites its case's progress line (dossiq#5322).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\MilestoneServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseMilestoneProgressListener;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CaseMilestoneProgressListenerTest extends TestCase {

	/**
	 * @var CaseFieldWriter&MockObject
	 */
	private CaseFieldWriter&MockObject $writer;

	/**
	 * @var MilestoneServiceInterface&MockObject
	 */
	private MilestoneServiceInterface&MockObject $milestones;

	protected function setUp(): void {
		$this->writer = $this->createMock(CaseFieldWriter::class);
		$this->milestones = $this->createMock(MilestoneServiceInterface::class);
	}//end setUp()

	private function listener(): CaseMilestoneProgressListener {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['milestone_record_schema' => '77', 'register' => '5', 'case_schema' => '9'][$key] ?? ''
		);
		$settings->method('getObjectService')->willReturn(new \stdClass());

		return new CaseMilestoneProgressListener(
			settingsService: $settings,
			milestones: $this->milestones,
			writer: $this->writer,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end listener()

	private function record(string $schema = '77'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('ms-1');
		$entity->setSchema($schema);
		$entity->setObject(['case' => 'case-1', 'milestoneDefinition' => 'def-2']);

		return $entity;
	}//end record()

	public function testAReachedMilestoneWritesTheLineOntoItsCase(): void {
		$this->milestones->method('getCaseProgressForCase')->with('case-1')->willReturn([
			'milestones' => [['label' => 'Received', 'reached' => true], ['label' => 'Documents complete', 'reached' => true], ['label' => 'Decision', 'reached' => false]],
			'reached' => 2,
			'total' => 3,
		]);
		$this->writer->expects($this->once())->method('write')->with(
			$this->anything(),
			'5',
			'9',
			['id' => 'case-1'],
			['milestoneProgress' => '2/3 Documents complete']
		);

		$this->listener()->handle(event: new ObjectCreatedEvent($this->record()));
	}//end testAReachedMilestoneWritesTheLineOntoItsCase()

	public function testAReversedMilestoneRewritesTheLine(): void {
		$this->milestones->method('getCaseProgressForCase')->willReturn(['milestones' => [], 'reached' => 0, 'total' => 3]);
		$this->writer->expects($this->once())->method('write')->with(
			$this->anything(),
			'5',
			'9',
			['id' => 'case-1'],
			['milestoneProgress' => '']
		);

		$this->listener()->handle(event: new ObjectDeletedEvent($this->record()));
	}//end testAReversedMilestoneRewritesTheLine()

	public function testAnotherSchemaIsLeftAlone(): void {
		$this->writer->expects($this->never())->method('write');

		$this->listener()->handle(event: new ObjectCreatedEvent($this->record(schema: '12')));
	}//end testAnotherSchemaIsLeftAlone()
}//end class
