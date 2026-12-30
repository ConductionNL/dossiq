<?php

/**
 * Unit test for ServiceRegistrar.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Registrar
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

namespace OCA\Dossiq\Tests\Unit\Service\Registrar;

use OCA\Dossiq\Service\Email\Filters\FilterPipeline;
use OCA\Dossiq\Service\External\Brk\BrkAdapterInterface;
use OCA\Dossiq\Service\External\Woz\WozAdapterInterface;
use OCA\Dossiq\Service\Registrar\ServiceRegistrar;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\AppHost\Bootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The service registrar runs every sub-registrar, so each seam they own is bound.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Registrar\ServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Dossiq\Dashboard\DashboardWidgetList::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Middleware\MiddlewareRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Repair\RepairPortRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\ContractBindings::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\AppHostRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\DecisionDocumentAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BespokeServiceRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\BrkRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ExternalRegisterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\MailIntakeRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\SubstitutableAdapterRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\WozRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Service\Registrar\ZgwPartsRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class ServiceRegistrarTest extends TestCase {

	/**
	 * One registration pass binds the seams of every sub-registrar, each once.
	 *
	 * @return void
	 */
	public function testEverySubRegistrarRuns(): void {
		Bootstrap::$adoptions = [];
		$services = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$services): void {
				$services[] = $name;
			}
		);

		(new ServiceRegistrar())->register(context: $context);

		foreach ([SettingsService::class, BrkAdapterInterface::class, WozAdapterInterface::class, FilterPipeline::class] as $seam) {
			$this->assertSame(1, count(array_keys($services, $seam, true)), $seam . ' is bound once');
		}

		// The AppHost adoption is part of the same pass.
		$this->assertCount(1, Bootstrap::$adoptions);
	}//end testEverySubRegistrarRuns()
}//end class
