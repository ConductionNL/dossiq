<?php

/**
 * Unit tests for BeschikkingArchive: a status that may not be archived is
 * refused before anything is ingested, an archived beschikking carries the
 * archive's answer and its TMLO metadata and logs the transition, and the
 * audit packet is built from the stored beschikking.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Service\Beschikking\ArchivalAdapterInterface;
use OCA\Dossiq\Service\Beschikking\AuditPacketBuilder;
use OCA\Dossiq\Service\Beschikking\BeschikkingArchive;
use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCA\Dossiq\Service\StateMachineService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Beschikking\BeschikkingArchive
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class BeschikkingArchiveTest extends TestCase {

	private StateMachineService&MockObject $stateMachine;

	private BeschikkingRepository&MockObject $repository;

	private ArchivalAdapterInterface&MockObject $adapter;

	private AuditPacketBuilder&MockObject $packet;

	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(StateMachineService::class);
		$this->repository = $this->createMock(BeschikkingRepository::class);
		$this->adapter = $this->createMock(ArchivalAdapterInterface::class);
		$this->packet = $this->createMock(AuditPacketBuilder::class);
	}//end setUp()

	private function archive(): BeschikkingArchive {
		return new BeschikkingArchive($this->stateMachine, $this->repository, $this->adapter, $this->packet);
	}//end archive()

	public function testAStatusThatMayNotBeArchivedIsRefusedBeforeIngest(): void {
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'draft']);
		$this->stateMachine->method('validateTransition')->willReturn(false);
		$this->adapter->expects($this->never())->method('ingest');
		$this->repository->expects($this->never())->method('save');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');
		$this->archive()->archive(decisionId: 'b-1');
	}//end testAStatusThatMayNotBeArchivedIsRefusedBeforeIngest()

	public function testAnArchivedBeschikkingCarriesTheArchivesAnswer(): void {
		$this->repository->method('requireBeschikking')->willReturn(
			[
				'currentStatus' => 'sent',
				'reference' => 'B-2026-000123',
				'announcementDate' => '2026-11-02',
				'mandateGranted' => ['approvedDate' => '2026-11-01T10:00:00+00:00'],
				'compositeContent' => ['fileId' => '77'],
			]
		);
		$this->stateMachine->method('validateTransition')->with('sent', 'archived')->willReturn(true);
		$this->adapter->expects($this->once())->method('ingest')
			->with(
				'b-1',
				'77',
				$this->callback(
					static fn (array $meta): bool => $meta['schema'] === 'TMLO-1.2'
						&& $meta['identificatieKenmerk'] === 'B-2026-000123'
						&& $meta['creatieDatum'] === '2026-11-01T10:00:00+00:00'
						&& $meta['announcementDate'] === '2026-11-02'
						&& $meta['bewaartermijn'] === 'P15Y'
				)
			)
			->willReturn(['archiveId' => 'arc-5', 'destructionDate' => '2041-11-02']);
		$this->repository->method('save')->willReturnArgument(0);
		$this->stateMachine->expects($this->once())->method('logTransition')
			->with('b-1', 'sent', 'archived', $this->anything());

		$saved = $this->archive()->archive(decisionId: 'b-1');

		$this->assertSame('archived', $saved['currentStatus']);
		$this->assertSame('arc-5', $saved['archive']['archiveId']);
		$this->assertSame('2041-11-02', $saved['archive']['destructionDate']);
		$this->assertSame('B-2026-000123', $saved['archive']['tmloMetadata']['identificatieKenmerk']);
		$this->assertNotSame('', $saved['archive']['archivedOn']);
	}//end testAnArchivedBeschikkingCarriesTheArchivesAnswer()

	public function testTheAuditPacketIsBuiltFromTheStoredBeschikking(): void {
		$stored = ['currentStatus' => 'signed', 'reference' => 'B-1'];
		$this->repository->method('requireBeschikking')->with('b-1')->willReturn($stored);
		$this->packet->expects($this->once())->method('build')->with('b-1', $stored)->willReturn('ZIP');

		$this->assertSame('ZIP', $this->archive()->auditPacket(decisionId: 'b-1'));
	}//end testTheAuditPacketIsBuiltFromTheStoredBeschikking()
}//end class
