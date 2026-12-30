<?php

/**
 * Unit tests for PortalAssertionGate.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\PortalAssertionGate;
use OCA\Dossiq\Portal\PortalAssertionVerifier;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A rejected assertion is counted; a failing count is logged and still answers 401.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\PortalAssertionGate::class)]
class PortalAssertionGateTest extends TestCase {

	/**
	 * A request from 10.0.0.1 carrying an assertion the verifier rejects.
	 *
	 * @return array{0: PortalAssertionVerifier, 1: IRequest}
	 */
	private function rejected(): array {
		$verifier = $this->createMock(PortalAssertionVerifier::class);
		$verifier->method('verify')->willReturn(null);
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('bad');
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		return [$verifier, $request];
	}//end rejected()

	/**
	 * A throttler that cannot count does not turn the 401 into a failure.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerIsLoggedAndStillAnswers401(): void {
		[$verifier, $request] = $this->rejected();
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')
			->with('portal_bucket', '10.0.0.1')
			->willThrowException(new RuntimeException('cache down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'PortalAssertionGate: registerAttempt failed',
			['action' => 'portal_bucket', 'error' => 'cache down']
		);

		$gate = new PortalAssertionGate(verifier: $verifier, throttler: $throttler, logger: $logger);
		$answer = $gate->claimsFor(request: $request, audiences: PortalAssertionGate::RESIDENTS, throttleAction: 'portal_bucket');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $answer->getStatus());
		$this->assertSame(['error' => 'unauthorized'], $answer->getData());
	}//end testAFailingThrottlerIsLoggedAndStillAnswers401()
}//end class
