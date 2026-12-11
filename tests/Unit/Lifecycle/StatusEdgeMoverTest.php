<?php

/**
 * Tests for the status edge mover (case-status-on-the-openregister-edges-lifecycle D-8, task 4.6).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Lifecycle\StatusEdgeMover;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class StatusEdgeMoverTest extends TestCase {

	private const TEMPLATE = [
		'transitions' => [
			['id' => 'e-open', 'fromStatus' => 'st-new', 'toStatus' => 'st-open'],
			['id' => 'e-close-from-new', 'fromStatus' => 'st-new', 'toStatus' => 'st-closed'],
			['id' => 'e-close', 'fromStatus' => ['id' => 'st-open'], 'toStatus' => ['uuid' => 'st-closed']],
		],
	];

	/**
	 * @var OpenRegisterCaseMovesInterface&MockObject
	 */
	private OpenRegisterCaseMovesInterface $moves;

	private function mover(?array $template = self::TEMPLATE): StatusEdgeMover {
		$templates = $this->createMock(WorkflowTemplateLoader::class);
		$templates->method('getTemplateForCase')->willReturn($template);
		$this->moves = $this->createMock(OpenRegisterCaseMovesInterface::class);

		return new StatusEdgeMover(templates: $templates, moves: $this->moves);
	}

	public function testTheEdgeFromTheCurrentStatusIsMovedAsTheSystem(): void {
		$mover = $this->mover();
		$this->moves->expects(self::once())->method('moveAsSystem')->with('case-1', 'e-close', [])->willReturn([]);

		self::assertNull($mover->moveTo(case: ['id' => 'case-1', 'status' => 'st-open'], statusId: 'st-closed'));
	}

	public function testAStatusReferenceAsAnObjectIsReadByItsId(): void {
		$mover = $this->mover();
		$this->moves->expects(self::once())->method('moveAsSystem')->with('case-1', 'e-close-from-new', [])->willReturn([]);

		self::assertNull($mover->moveTo(case: ['id' => 'case-1', 'status' => ['id' => 'st-new']], statusId: 'st-closed'));
	}

	public function testNoEdgeFromTheCurrentStatusRefusesAndMovesNothing(): void {
		$mover = $this->mover();
		$this->moves->expects(self::never())->method('moveAsSystem');

		self::assertSame(StatusEdgeMover::NO_EDGE, $mover->moveTo(case: ['id' => 'case-1', 'status' => 'st-open'], statusId: 'st-new'));
	}

	public function testACaseWithoutATemplateRefuses(): void {
		$mover = $this->mover(null);
		$this->moves->expects(self::never())->method('moveAsSystem');

		self::assertSame(StatusEdgeMover::NO_EDGE, $mover->moveTo(case: ['id' => 'case-1', 'status' => 'st-new'], statusId: 'st-open'));
	}

	public function testACaseAlreadyAtTheStatusIsLeftAlone(): void {
		$mover = $this->mover();
		$this->moves->expects(self::never())->method('moveAsSystem');

		self::assertNull($mover->moveTo(case: ['id' => 'case-1', 'status' => 'st-open'], statusId: 'st-open'));
	}
}
