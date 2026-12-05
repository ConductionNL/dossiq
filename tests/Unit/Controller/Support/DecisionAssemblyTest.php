<?php

/**
 * Unit tests for DecisionAssembly.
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

use InvalidArgumentException;
use OCA\Dossiq\Controller\Support\DecisionAssembly;
use OCA\Dossiq\Kernel\Contracts\DisclosureDecisionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the decision assembly and its answers.
 */
final class DecisionAssemblyTest extends TestCase {

	/**
	 * Invalid decision data is a 422, and a failure is a logged 500.
	 *
	 * @return void
	 */
	public function testInvalidDataIs422AndAFailureALogged500(): void {
		$decisions = $this->createMock(originalClassName: DisclosureDecisionServiceInterface::class);
		$decisions->method('assembleDecision')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new InvalidArgumentException('no outcome')),
			$this->throwException(exception: new RuntimeException('store down'))
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$assembly = new DecisionAssembly(decisionService: $decisions, l10n: $this->createMock(originalClassName: IL10N::class), logger: $logger);

		$invalid = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => '']);
		$failed = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => '']);

		self::assertSame(
			expected: [Http::STATUS_UNPROCESSABLE_ENTITY, Http::STATUS_INTERNAL_SERVER_ERROR],
			actual: [$invalid->getStatus(), $failed->getStatus()]
		);
	}//end testInvalidDataIs422AndAFailureALogged500()
}//end class
