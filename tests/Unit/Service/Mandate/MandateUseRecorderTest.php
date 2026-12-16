<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\MandateUseRecorder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The uses a committed move's guards confirmed are recorded in decidiq.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
final class MandateUseRecorderTest extends TestCase {

	/**
	 * Only a passed guard that confirmed an authority and names actor and act is recorded.
	 *
	 * @return void
	 */
	public function testRecordsOnlyConfirmedUses(): void {
		$asked    = [];
		$mandates = $this->createMock(DecidiqMandates::class);
		$mandates->method('recordUse')->willReturnCallback(
			static function (string $actor, string $act, string $caseId, ?int $amountCents = null) use (&$asked): bool {
				$asked[] = [$actor, $act, $caseId, $amountCents];
				return $act !== 'refused-act';
			}
		);
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context = []) use (&$logged): void {
				$logged[] = $context['act'];
			}
		);

		$confirmed = static fn (string $act, mixed $cents = null, bool $passed = true): array => [
			'type'    => 'delegatedAuthority',
			'passed'  => $passed,
			'details' => ['authority' => 'confirmed', 'use' => ['actor' => 'anna', 'act' => $act, 'amountCents' => $cents]],
		];
		$guards    = [
			$confirmed('sign', 125050),
			$confirmed('refused-act'),
			$confirmed('not-passed', null, false),
			$confirmed('cents-as-text', '99'),
			['type' => 'role', 'passed' => true],
			['type' => 'delegatedAuthority', 'passed' => true, 'details' => ['authority' => 'confirmed']],
			['type' => 'delegatedAuthority', 'passed' => true, 'details' => ['authority' => 'confirmed', 'use' => ['actor' => ' ', 'act' => 'x']]],
			'not a snapshot',
		];

		$recorded = (new MandateUseRecorder(mandates: $mandates, logger: $logger))->recordConfirmed(caseId: 'case-1', evaluatedGuards: $guards);

		$this->assertSame(2, $recorded);
		$this->assertSame(
			[['anna', 'sign', 'case-1', 125050], ['anna', 'refused-act', 'case-1', null], ['anna', 'cents-as-text', 'case-1', null]],
			$asked
		);
		$this->assertSame(['refused-act'], $logged);
	}//end testRecordsOnlyConfirmedUses()
}//end class
