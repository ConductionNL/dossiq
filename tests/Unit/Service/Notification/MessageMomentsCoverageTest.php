<?php

/**
 * MessageMoments malformed decision list test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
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
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\Notification\MessageMoments;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A decision list that is not a list reads as no decisions.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\MessageMoments::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
class MessageMomentsCoverageTest extends TestCase {

	/**
	 * Decisions stored as a string before mean every decision after is new; as a string after, none is.
	 *
	 * @return void
	 */
	public function testAMalformedDecisionListReadsAsNone(): void {
		$moments = new MessageMoments();
		$never = static fn (string $id): bool => false;

		$this->assertSame(
			expected: [['moment' => MessageMoments::DECISION_MADE, 'occurrence' => 'dec-1']],
			actual: $moments->reached(after: ['decisions' => ['dec-1']], before: ['decisions' => 'dec-1'], isFinal: $never)
		);
		$this->assertSame(
			expected: [],
			actual: $moments->reached(after: ['decisions' => 'dec-2'], before: ['decisions' => []], isFinal: $never)
		);
	}//end testAMalformedDecisionListReadsAsNone()
}//end class
