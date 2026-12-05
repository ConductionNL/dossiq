<?php

/**
 * Saving the clearance map or the default clearance rewrites the document schema's clearances at once.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseDocuments\DocumentClearanceProjector;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests the clearance projection on {@see SettingsService::updateSettings()}.
 */
class SettingsServiceClearanceSaveTest extends TestCase {

	/**
	 * Save the given settings and count the projections.
	 *
	 * @param array<string, mixed> $data              The settings posted.
	 * @param bool                 $projectorExists Whether the container holds the projector.
	 *
	 * @return int How often the projector ran.
	 */
	private function save(array $data, bool $projectorExists=true): int {
		$runs      = 0;
		$projector = $this->createMock(originalClassName: DocumentClearanceProjector::class);
		$projector->method('reapply')->willReturnCallback(
			static function () use (&$runs): bool {
				$runs++;
				return true;
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturnCallback(
			static fn (string $id): bool => ($id === SettingsService::DOCUMENT_CLEARANCES && $projectorExists === true)
		);
		$container->method('get')->willReturn($projector);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$service = new SettingsService(
			appConfig: $appConfig,
			appManager: $this->createMock(originalClassName: IAppManager::class),
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$service->updateSettings(data: $data);

		return $runs;
	}//end save()

	/**
	 * The container name is the projector's class.
	 *
	 * @return void
	 */
	public function testTheContainerNameIsTheProjector(): void {
		$this->assertSame(expected: DocumentClearanceProjector::class, actual: SettingsService::DOCUMENT_CLEARANCES);
	}//end testTheContainerNameIsTheProjector()

	/**
	 * A saved map or default projects once.
	 *
	 * @return void
	 */
	public function testASavedMapOrDefaultProjectsOnce(): void {
		$this->assertSame(expected: 1, actual: $this->save(data: ['dossier_clearance_group_map' => 'juristen:geheim']));
		$this->assertSame(expected: 1, actual: $this->save(data: ['dossier_default_clearance' => 'intern']));
		$this->assertSame(
			expected: 1,
			actual: $this->save(data: ['dossier_clearance_group_map' => '', 'dossier_default_clearance' => 'intern'])
		);
	}//end testASavedMapOrDefaultProjectsOnce()

	/**
	 * A save of other keys, or with the projector absent, projects nothing.
	 *
	 * @return void
	 */
	public function testOtherSavesDoNotProject(): void {
		$this->assertSame(expected: 0, actual: $this->save(data: ['register' => '9']));
		$this->assertSame(expected: 0, actual: $this->save(data: ['dossier_clearance_group_map' => null]));
		$this->assertSame(expected: 0, actual: $this->save(data: ['dossier_default_clearance' => 'intern'], projectorExists: false));
	}//end testOtherSavesDoNotProject()

	/**
	 * The repair step's entry answers what the projector answers, and false without it.
	 *
	 * @return void
	 */
	public function testReapplyAnswersWhatTheProjectorAnswers(): void {
		$projector = $this->createMock(originalClassName: DocumentClearanceProjector::class);
		$projector->method('reapply')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturnOnConsecutiveCalls(true, false);
		$container->method('get')->willReturn($projector);
		$service = new SettingsService(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			appManager: $this->createMock(originalClassName: IAppManager::class),
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$this->assertTrue(condition: $service->reapplyDocumentClearances());
		$this->assertFalse(condition: $service->reapplyDocumentClearances());
	}//end testReapplyAnswersWhatTheProjectorAnswers()
}//end class
