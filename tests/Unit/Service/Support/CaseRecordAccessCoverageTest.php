<?php

/**
 * CaseRecordAccess status-move write tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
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
 *
 * @spec openspec/changes/archive/2026-12-07-case-status-on-the-openregister-edges-lifecycle/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\CaseRecordAccess;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Writing a case whose status moves: a plain write without the edges, a refusal when the move fails.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Support\CaseRecordAccess::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseRecordAccessCoverageTest extends TestCase {

	/**
	 * The data written through updateObject, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A record access over a recording object service.
	 *
	 * @param OpenRegisterCaseMovesInterface|null $moves The edges, or none.
	 *
	 * @return CaseRecordAccess The access.
	 */
	private function records(?OpenRegisterCaseMovesInterface $moves): CaseRecordAccess {
		$objectService = new class ($this->written) {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<string, mixed>> $written The sink.
			 */
			public function __construct(private array &$written) {
			}

			/**
			 * Record a write.
			 *
			 * @param string               $objectId The id.
			 * @param array<string, mixed> $data     The data.
			 *
			 * @return void
			 */
			public function updateObject(string $objectId, array $data): void {
				$this->written[] = $data;
			}
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap([['register', '', '1'], ['case_schema', '', '2']]);

		return new CaseRecordAccess(
			settingsService: $settings,
			store: $this->createMock(originalClassName: CaseTypeStore::class),
			done: 'closed',
			moves: $moves,
		);
	}//end records()

	/**
	 * Without the edges the case is written as given, its new status included.
	 *
	 * @return void
	 */
	public function testWithoutEdgesTheStatusIsWrittenDirectly(): void {
		$this->records(moves: null)->writeMovingStatus(caseId: 'c1', case: ['status' => 'closed'], rule: 'r', fromStatus: 'open');

		self::assertSame(expected: [['status' => 'closed']], actual: $this->written);
	}//end testWithoutEdgesTheStatusIsWrittenDirectly()

	/**
	 * With the edges the case keeps its old status in the write; a failing move refuses.
	 *
	 * @return void
	 */
	public function testAFailingMoveRefuses(): void {
		$moves = $this->createMock(originalClassName: OpenRegisterCaseMovesInterface::class);
		$moves->expects($this->once())->method('moveOffTheEdges')
			->with('c1', 'closed', 'Case closed')
			->willThrowException(new RuntimeException('edge down'));

		try {
			$this->records(moves: $moves)->writeMovingStatus(caseId: 'c1', case: ['status' => 'closed'], rule: 'case-close', fromStatus: 'open');
			self::fail(message: 'expected a refusal');
		} catch (RefusedException $e) {
			self::assertSame(expected: 'case-close', actual: $e->getRule());
			self::assertSame(expected: 'The case was not closed, because its new status could not be set.', actual: $e->getSentence());
			self::assertSame(expected: RefusedException::STATUS_INDETERMINATE, actual: $e->getStatus());
			self::assertInstanceOf(expected: RuntimeException::class, actual: $e->getPrevious());
		}

		self::assertSame(expected: [['status' => 'open']], actual: $this->written, message: 'written with the old status, the edge sets the new one');
	}//end testAFailingMoveRefuses()
}//end class
