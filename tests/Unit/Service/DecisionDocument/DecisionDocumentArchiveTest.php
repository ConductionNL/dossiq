<?php

/**
 * Unit tests for what is kept of a beschikking: its archived copy and its audit packet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\ArchivalAdapterInterface;
use OCA\Dossiq\Service\DecisionDocument\AuditPacketBuilder;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionMoves;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Pins the refusal before ingest, the archive record with its TMLO metadata, and the audit packet's source.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
class DecisionDocumentArchiveTest extends TestCase {

	/**
	 * The state-machine guard.
	 *
	 * @var DecisionMoves&MockObject
	 */
	private DecisionMoves&MockObject $stateMachine;

	/**
	 * Beschikking persistence.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository&MockObject $repository;

	/**
	 * The durable store.
	 *
	 * @var ArchivalAdapterInterface&MockObject
	 */
	private ArchivalAdapterInterface&MockObject $adapter;

	/**
	 * The audit packet builder.
	 *
	 * @var AuditPacketBuilder&MockObject
	 */
	private AuditPacketBuilder&MockObject $packet;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(originalClassName: DecisionMoves::class);
		$this->repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$this->adapter = $this->createMock(originalClassName: ArchivalAdapterInterface::class);
		$this->packet = $this->createMock(originalClassName: AuditPacketBuilder::class);
	}//end setUp()

	/**
	 * The archive under test.
	 *
	 * @return DecisionDocumentArchive
	 */
	private function archive(): DecisionDocumentArchive {
		$kinds = $this->createMock(originalClassName: MandaatVerifier::class);
		$kinds->method('definitionFor')->willReturn(new DecisionDocumentDefinition(kind: 'beschikking', block: MandaatVerifier::DEFAULTS));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$lifecycle = new DecisionDocumentLifecycle(
			validator: new DecisionDocumentValidator(container: $container),
			numberer: $this->createMock(originalClassName: DocumentSeriesNumberer::class),
			container: $container,
		);

		return new DecisionDocumentArchive(
			steps: new DecisionDocumentSteps(kinds: $kinds, lifecycle: $lifecycle, moves: $this->stateMachine),
			repository: $this->repository,
			archivalAdapter: $this->adapter,
			auditPacket: $this->packet,
		);
	}//end archive()

	/**
	 * A status that may not be archived is refused before anything is ingested or saved.
	 *
	 * @return void
	 */
	public function testAStatusThatMayNotBeArchivedIsRefusedBeforeIngest(): void {
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'draft']);
		$this->stateMachine->method('allowsMove')->willReturn(false);
		$this->adapter->expects($this->never())->method('ingest');
		$this->repository->expects($this->never())->method('save');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'invalid_transition');
		$this->archive()->archive(decisionId: 'b-1');
	}//end testAStatusThatMayNotBeArchivedIsRefusedBeforeIngest()

	/**
	 * A move the core does not allow is refused before anything is ingested, whatever the declared lifecycle said.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testAMoveTheCoreRefusesIsRefusedBeforeIngest(): void {
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'signed']);
		$this->stateMachine->method('allowsMove')->willReturn(true);
		$this->adapter->expects($this->never())->method('ingest');
		$this->repository->expects($this->never())->method('save');

		try {
			$this->archive()->archive(decisionId: 'b-1');
			$this->fail(message: 'A signed beschikking was archived before it was sent.');
		} catch (RefusedException $e) {
			$this->assertSame(expected: 'decision-document-transition', actual: $e->getRule());
		}
	}//end testAMoveTheCoreRefusesIsRefusedBeforeIngest()

	/**
	 * A beschikking whose receipt was confirmed archives as a sent one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testAConfirmedReceiptArchivesAsASentBeschikking(): void {
		$this->repository->method('requireBeschikking')->willReturn(['currentStatus' => 'received-confirmation', 'compositeContent' => ['fileId' => '9']]);
		$this->stateMachine->method('allowsMove')->willReturn(true);
		$this->adapter->expects($this->once())->method('ingest')->willReturn(['archiveId' => 'arc-6', 'destructionDate' => '2041-12-08']);
		$this->repository->method('save')->willReturnArgument(0);
		$this->stateMachine->expects($this->once())->method('logTransition')
			->with('b-1', 'received-confirmation', 'archived', ['actor' => 'systeem', 'actorType' => 'systeem', 'trigger' => 'automatic']);

		$this->assertSame(expected: 'archived', actual: $this->archive()->archive(decisionId: 'b-1')['currentStatus']);
	}//end testAConfirmedReceiptArchivesAsASentBeschikking()

	/**
	 * An archived beschikking carries the archive's answer and its TMLO metadata, and logs the move.
	 *
	 * @return void
	 */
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
		$this->stateMachine->method('allowsMove')->with('b-1', 'archived')->willReturn(true);
		$this->adapter->expects($this->once())->method('ingest')
			->with(
				'b-1',
				'77',
				$this->callback(
					callback: static fn (array $meta): bool => $meta['schema'] === 'TMLO-1.2'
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

		$this->assertSame(expected: 'archived', actual: $saved['currentStatus']);
		$this->assertSame(expected: 'arc-5', actual: $saved['archive']['archiveId']);
		$this->assertSame(expected: '2041-11-02', actual: $saved['archive']['destructionDate']);
		$this->assertSame(expected: 'B-2026-000123', actual: $saved['archive']['tmloMetadata']['identificatieKenmerk']);
		$this->assertNotSame(expected: '', actual: $saved['archive']['archivedOn']);
	}//end testAnArchivedBeschikkingCarriesTheArchivesAnswer()

	/**
	 * The audit packet is built from the beschikking as stored.
	 *
	 * @return void
	 */
	public function testTheAuditPacketIsBuiltFromTheStoredBeschikking(): void {
		$stored = ['currentStatus' => 'signed', 'reference' => 'B-1'];
		$this->repository->method('requireBeschikking')->with('b-1')->willReturn($stored);
		$this->packet->expects($this->once())->method('build')->with('b-1', $stored)->willReturn('ZIP');

		$this->assertSame(expected: 'ZIP', actual: $this->archive()->auditPacket(decisionId: 'b-1'));
	}//end testTheAuditPacketIsBuiltFromTheStoredBeschikking()
}//end class
