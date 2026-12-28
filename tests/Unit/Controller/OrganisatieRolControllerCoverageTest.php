<?php

/**
 * OrganisatieRolController delete-failure tests.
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
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use LogicException;
use OCA\Dossiq\Controller\OrganisatieRolController;
use OCA\Dossiq\Kernel\Contracts\MandaatRegistryServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\OrganisatieRolController::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\RegistryObjectWrite::class)]
class OrganisatieRolControllerCoverageTest extends TestCase {

	/**
	 * An unexpected failure while deleting is logged and answered with 500.
	 *
	 * @return void
	 */
	public function testUnexpectedDeleteFailureAnswers500(): void {
		$registry = $this->createMock(originalClassName: MandaatRegistryServiceInterface::class);
		$registry->method('list')->willReturn([['@self' => ['id' => 'role-7'], 'roleName' => 'A']]);
		$registry->expects($this->once())->method('deleteRole')->with('role-7')
			->willThrowException(new LogicException('disk gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Failed to delete OrganisatieRol role-7: disk gone',
			['app' => 'dossiq']
		);

		$controller = new OrganisatieRolController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			registry: $registry,
			logger: $logger,
		);
		$response = $controller->rollenDestroy(id: 'role-7');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Failed to delete role: disk gone'], actual: $response->getData());
	}//end testUnexpectedDeleteFailureAnswers500()

	/**
	 * Deleting a role the register does not hold answers 404 and deletes nothing.
	 *
	 * @return void
	 */
	public function testDeletingAnUnknownRoleAnswers404(): void {
		$registry = $this->createMock(originalClassName: MandaatRegistryServiceInterface::class);
		$registry->method('list')->willReturn(value: [['@self' => ['id' => 'role-7'], 'roleName' => 'A']]);
		$registry->expects($this->never())->method('deleteRole');

		$controller = new OrganisatieRolController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			registry: $registry,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$response = $controller->rollenDestroy(id: 'role-unknown');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Not found'], actual: $response->getData());
	}//end testDeletingAnUnknownRoleAnswers404()
}//end class
