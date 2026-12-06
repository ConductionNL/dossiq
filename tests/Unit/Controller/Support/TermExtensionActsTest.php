<?php

/**
 * Unit tests for TermExtensionActs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\TermExtensionActs;
use OCA\Dossiq\Kernel\Contracts\DisclosureDeadlineServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * Tests the term extension and its notice.
 */
final class TermExtensionActsTest extends TestCase {

	/**
	 * Without a sender the extension stands and the answer says the requester was not told.
	 *
	 * @return void
	 */
	public function testWithoutASenderTheRequesterIsNotTold(): void {
		$deadlines = $this->createMock(originalClassName: DisclosureDeadlineServiceInterface::class);
		$deadlines->method('extendDeadline')->willReturn(['caseId' => 'c-1', 'deadline' => '2026-12-30']);

		$data = (new TermExtensionActs(deadlineService: $deadlines))->extend(caseId: 'c-1', reason: 'complex request')->getData();

		self::assertSame(
			expected: ['2026-12-30', 'not-sent', 'notice-not-wired'],
			actual: [$data['deadline'], $data['noticeStatus'], $data['noticeReasonCode']]
		);
	}//end testWithoutASenderTheRequesterIsNotTold()
}//end class
