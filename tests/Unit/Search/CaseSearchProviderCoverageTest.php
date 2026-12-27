<?php

/**
 * CaseSearchProvider identity and ordering tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Search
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Search;

use OCA\Dossiq\Search\CaseSearchProvider;
use OCA\Dossiq\Service\SettingsService;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The provider has a stable id and leads the results inside dossiq only.
 */
#[CoversClass(\OCA\Dossiq\Search\CaseSearchProvider::class)]
class CaseSearchProviderCoverageTest extends TestCase {

	/**
	 * The provider.
	 *
	 * @return CaseSearchProvider
	 */
	private function provider(): CaseSearchProvider {
		return new CaseSearchProvider(
			settingsService: $this->createMock(originalClassName: SettingsService::class),
			l10n: $this->createMock(originalClassName: IL10N::class),
			urls: $this->createMock(originalClassName: IURLGenerator::class)
		);
	}//end provider()

	/**
	 * The id is stable.
	 *
	 * @return void
	 */
	public function testTheIdIsStable(): void {
		$this->assertSame(expected: 'dossiq_cases', actual: $this->provider()->getId());
	}//end testTheIdIsStable()

	/**
	 * Inside a dossiq route cases come first; elsewhere they take their usual place.
	 *
	 * @return void
	 */
	public function testCasesLeadOnlyInsideDossiq(): void {
		$provider = $this->provider();

		$this->assertSame(expected: -1, actual: $provider->getOrder(route: 'dossiq.page.index', routeParameters: []));
		$this->assertSame(expected: 35, actual: $provider->getOrder(route: 'files.view.index', routeParameters: []));
		$this->assertSame(expected: 35, actual: $provider->getOrder(route: 'dossiqx.page.index', routeParameters: []));
	}//end testCasesLeadOnlyInsideDossiq()
}//end class
