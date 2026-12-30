<?php

/**
 * Dossiq RunningTermCompletion test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\Term\RunningTermCompletion;
use OCA\Dossiq\Service\TermKind;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Only the running terms of the kind, for the decision or for none named, are completed.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Service\Term\RunningTermCompletion::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class RunningTermCompletionTest extends TestCase {
	/**
	 * The matching running terms complete; others stay.
	 *
	 * @return void
	 */
	public function testOnlyTheMatchingRunningTermsComplete(): void {
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->with('case-1')->willReturn(
			[
				['id' => 'mine', 'kind' => TermKind::REMEDY, 'decision' => 'dec-1', 'status' => 'lopend'],
				['id' => 'unnamed', 'kind' => TermKind::REMEDY, 'status' => 'verlengd'],
				['id' => 'other', 'kind' => TermKind::REMEDY, 'decision' => 'dec-2', 'status' => 'lopend'],
				['id' => 'done', 'kind' => TermKind::REMEDY, 'decision' => 'dec-1', 'status' => 'exceeded'],
				['id' => 'stat', 'kind' => TermKind::STATUTORY, 'status' => 'lopend'],
			]
		);
		$completed = [];
		$terms->method('markTermijnCompleted')->willReturnCallback(
			static function (string $termInstanceId, $date = null, string $link = '', string $rationale = '') use (&$completed): array {
				$completed[] = $termInstanceId . ':' . $rationale;
				return [];
			}
		);

		$count = (new RunningTermCompletion(terms: $terms, logger: $this->createMock(LoggerInterface::class)))
			->complete(caseId: 'case-1', kind: TermKind::REMEDY, decisionId: 'dec-1', rationale: 'In time.');

		$this->assertSame(2, $count);
		$this->assertSame(['mine:In time.', 'unnamed:In time.'], $completed);
	}//end testOnlyTheMatchingRunningTermsComplete()

	/**
	 * A store that cannot be asked is logged and completes nothing.
	 *
	 * @return void
	 */
	public function testAStoreFailureIsLogged(): void {
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->willThrowException(new RefusedException(rule: 'x', sentence: 'down', status: 503));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertSame(0, (new RunningTermCompletion(terms: $terms, logger: $logger))->complete(caseId: 'c', kind: TermKind::REMEDY, decisionId: '', rationale: ''));
	}//end testAStoreFailureIsLogged()
}//end class
