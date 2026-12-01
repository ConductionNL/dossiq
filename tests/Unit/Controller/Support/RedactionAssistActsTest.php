<?php

/**
 * Unit tests for RedactionAssistActs.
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
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\RedactionAssistActs;
use OCA\Dossiq\Kernel\Contracts\DisclosureAnonymisationAssistServiceInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the assisted redaction proposal.
 */
final class RedactionAssistActsTest extends TestCase {

	/**
	 * A proposal that fails is a logged 400 that carries the failure.
	 *
	 * @return void
	 */
	public function testAFailedProposalIsALogged400(): void {
		$assist = $this->createMock(originalClassName: DisclosureAnonymisationAssistServiceInterface::class);
		$assist->method('proposeSpans')->willThrowException(new RuntimeException('model unavailable'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('reviewer');

		$response = (new RedactionAssistActs(anonymisationAssist: $assist, logger: $logger))
			->propose(document: ['caseId' => 'c-1', 'documentRef' => 'd-1'], user: $user, text: 'Jan woont hier.');

		self::assertSame(expected: [Http::STATUS_BAD_REQUEST, ['error' => 'model unavailable']], actual: [$response->getStatus(), $response->getData()]);
	}//end testAFailedProposalIsALogged400()
}//end class
