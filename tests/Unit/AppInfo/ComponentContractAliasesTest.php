<?php

/**
 * Contribution and integration contract registrar unit tests
 *
 * Each registrar aliases its kernel contract to the implementation that
 * lives in its own component, and to nothing else.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Contribution\CaseTypeContributionRegistry;
use OCA\Dossiq\Contribution\ContributionContractRegistrar;
use OCA\Dossiq\Integration\CaseLeafProvider;
use OCA\Dossiq\Integration\IntegrationContractRegistrar;
use OCA\Dossiq\Kernel\Contracts\CaseLeafProviderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeContributionRegistryInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Contribution\ContributionContractRegistrar::class)]
#[CoversClass(\OCA\Dossiq\Integration\IntegrationContractRegistrar::class)]
class ComponentContractAliasesTest extends TestCase {

	/**
	 * The aliases a registrar makes, as alias => target.
	 *
	 * @param object $registrar A registrar with register(IRegistrationContext).
	 *
	 * @return array<string, string> The aliases.
	 */
	private function aliasesOf(object $registrar): array {
		$aliases = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);
		$context->expects($this->never())->method('registerService');
		$context->expects($this->never())->method('registerEventListener');

		$registrar->register(context: $context);

		return $aliases;
	}//end aliasesOf()

	/**
	 * The contribution registry contract resolves to the component's registry.
	 *
	 * @return void
	 */
	public function testTheContributionRegistryContractIsAliased(): void {
		$this->assertSame(
			expected: [CaseTypeContributionRegistryInterface::class => CaseTypeContributionRegistry::class],
			actual: $this->aliasesOf(registrar: new ContributionContractRegistrar())
		);
	}//end testTheContributionRegistryContractIsAliased()

	/**
	 * The case leaf contract resolves to the integration component's provider.
	 *
	 * @return void
	 */
	public function testTheCaseLeafContractIsAliased(): void {
		$this->assertSame(
			expected: [CaseLeafProviderInterface::class => CaseLeafProvider::class],
			actual: $this->aliasesOf(registrar: new IntegrationContractRegistrar())
		);
	}//end testTheCaseLeafContractIsAliased()
}//end class
