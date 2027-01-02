<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\StatusMoveRequest;
use PHPUnit\Framework\TestCase;

/**
 * What a move request carries and what it leaves to the session.
 *
 * @covers \OCA\Dossiq\Service\Transitions\StatusMoveRequest
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class StatusMoveRequestTest extends TestCase {

	/**
	 * Only the target is required; comment, user and result type stay null.
	 *
	 * @return void
	 */
	public function testOnlyTheTargetIsRequired(): void {
		$request = new StatusMoveRequest(target: 't1');

		self::assertSame(expected: 't1', actual: $request->target);
		self::assertNull(actual: $request->comment);
		self::assertNull(actual: $request->userId);
		self::assertNull(actual: $request->resultTypeId);
	}//end testOnlyTheTargetIsRequired()

	/**
	 * Every field given is carried as given.
	 *
	 * @return void
	 */
	public function testEveryFieldIsCarried(): void {
		$request = new StatusMoveRequest(target: 'st-1', comment: 'Done', userId: 'admin', resultTypeId: 'rt-1');

		self::assertSame(expected: ['st-1', 'Done', 'admin', 'rt-1'], actual: [$request->target, $request->comment, $request->userId, $request->resultTypeId]);
	}//end testEveryFieldIsCarried()
}//end class
