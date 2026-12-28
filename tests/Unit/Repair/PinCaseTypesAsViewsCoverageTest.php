<?php

/**
 * PinCaseTypesAsViews empty-register test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 * @spec openspec/specs/case-type-navigation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\CaseTypeViewsInterface;
use OCA\Dossiq\Kernel\Contracts\MenuCaseTypesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\PinCaseTypesAsViews;
use OCP\IConfig;
use OCP\IUserManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without case types there is nothing to carry over, and no user is visited.
 */
#[CoversClass(\OCA\Dossiq\Repair\PinCaseTypesAsViews::class)]
class PinCaseTypesAsViewsCoverageTest extends TestCase {

	/**
	 * An empty register is reported and no user is touched.
	 *
	 * @return void
	 */
	public function testAnEmptyRegisterCarriesNothingOver(): void {
		$menu = $this->createMock(originalClassName: MenuCaseTypesServiceInterface::class);
		$menu->expects($this->once())->method('visibleCaseTypes')->willReturn([]);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects($this->never())->method($this->anything());
		$views = $this->createMock(originalClassName: CaseTypeViewsInterface::class);
		$views->expects($this->never())->method($this->anything());
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('PinCaseTypesAsViews: no case types yet; nothing to carry over.');

		$step = new PinCaseTypesAsViews(
			config: $this->createMock(originalClassName: IConfig::class),
			userManager: $users,
			menuCaseTypes: $menu,
			caseTypeViews: $views,
			settings: $this->createMock(originalClassName: SettingsServiceInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: 'Add the case types each user pinned to their menu views', actual: $step->getName());
		$step->run(output: $output);
	}//end testAnEmptyRegisterCarriesNothingOver()
}//end class
