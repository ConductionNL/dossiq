<?php

/**
 * ConsultationLinkController password tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\ConsultationLinkController;
use OCA\Dossiq\Kernel\Contracts\ConsultationAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\ExternalConsultationLinkServiceInterface;
use OCA\Dossiq\Service\Consultation\ConsultationAccess;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The optional password on an external consultation link.
 */
#[CoversClass(\OCA\Dossiq\Controller\ConsultationLinkController::class)]
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationAccess::class)]
class ConsultationLinkControllerCoverageTest extends TestCase {

	/**
	 * Invite with the given request body, asserting the password the service receives.
	 *
	 * @param array<string, mixed> $body     The request body.
	 * @param string|null          $password The password expected at the service.
	 *
	 * @return integer The response status.
	 */
	private function invite(array $body, ?string $password): int {
		$guard = $this->createMock(originalClassName: ConsultationAccessGuardInterface::class);
		$guard->method('authorize')->willReturn(new ConsultationAccess());
		$guard->method('requestBody')->willReturn($body);
		$guard->method('currentUid')->willReturn('jan');
		$links = $this->createMock(originalClassName: ExternalConsultationLinkServiceInterface::class);
		$links->expects($this->once())->method('invite')->with('cons-1', 'jan', $this->identicalTo(value: $password))->willReturn(['token' => 't']);

		$controller = new ConsultationLinkController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			accessGuard: $guard,
			externalLinks: $links,
		);

		return $controller->externalLink(id: 'cons-1')->getStatus();
	}//end invite()

	/**
	 * An empty password is no password.
	 *
	 * @return void
	 */
	public function testAnEmptyPasswordIsNone(): void {
		$this->assertSame(expected: Http::STATUS_CREATED, actual: $this->invite(body: ['password' => ''], password: null));
	}//end testAnEmptyPasswordIsNone()

	/**
	 * A given password reaches the service as text.
	 *
	 * @return void
	 */
	public function testAGivenPasswordIsPassedOn(): void {
		$this->assertSame(expected: Http::STATUS_CREATED, actual: $this->invite(body: ['password' => 1234], password: '1234'));
	}//end testAGivenPasswordIsPassedOn()
}//end class
