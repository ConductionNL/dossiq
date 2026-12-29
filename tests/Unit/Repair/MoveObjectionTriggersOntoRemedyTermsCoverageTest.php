<?php

/**
 * MoveObjectionTriggersOntoRemedyTerms read and switch-off failure tests.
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\MoveObjectionTriggersOntoRemedyTerms;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Repair\MoveObjectionTriggersOntoRemedyTerms::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ObjectionTriggerRebind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
class MoveObjectionTriggersOntoRemedyTermsCoverageTest extends TestCase {

	/**
	 * The step over the given object service, binding every trigger's decision.
	 *
	 * @param object          $objects The object service.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return MoveObjectionTriggersOntoRemedyTerms The step.
	 */
	private function step(object $objects, LoggerInterface $logger): MoveObjectionTriggersOntoRemedyTerms {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'bezwaar_trigger_schema' => 'bezwaarTrigger'][$key] ?? '')
		);
		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturn([]);
		$decisions = $this->createMock(DecisionDocumentRepository::class);
		$decisions->method('find')->willReturnCallback(static fn (string $id): array => ['id' => $id, 'caseId' => 'case-1']);
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->method('bindTerm')->willReturn(['id' => 'ti']);

		return new MoveObjectionTriggersOntoRemedyTerms(
			settingsService: $settings,
			terms: $terms,
			remedies: $remedies,
			decisions: $decisions,
			logger: $logger,
		);
	}//end step()

	/**
	 * Unreadable triggers are logged and the step reports nothing moved.
	 *
	 * @return void
	 */
	public function testUnreadableTriggersAreLogged(): void {
		$objects = new class {
			/**
			 * Fails the search.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>> Never.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				throw new RuntimeException('search down');
			}//end searchObjectsBySlug()
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Dossiq: the objection-period triggers could not be read', ['error' => 'search down']);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('Remedy terms: 0 bound, 0 already bound, 0 triggers left on their own timer.');

		$this->step(objects: $objects, logger: $logger)->run(output: $output);
	}//end testUnreadableTriggersAreLogged()

	/**
	 * A bound trigger that cannot be switched off is logged and still counted as bound.
	 *
	 * @return void
	 */
	public function testAFailingSwitchOffIsLogged(): void {
		$objects = new class {
			/**
			 * One active trigger.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>> The triggers.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				return [['uuid' => 'trg-9', 'decisionId' => 'dec-9', 'announcementDate' => '2027-03-01']];
			}//end searchObjectsBySlug()

			/**
			 * Fails the patch.
			 *
			 * @param object $patch The patch.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function patchObject(object $patch): array {
				throw new RuntimeException('write refused');
			}//end patchObject()
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: a handed-over objection-period trigger could not be switched off',
			['trigger' => 'trg-9', 'error' => 'write refused']
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');
		$output->expects($this->once())->method('info')
			->with('Remedy terms: 1 bound, 0 already bound, 0 triggers left on their own timer.');

		$this->step(objects: $objects, logger: $logger)->run(output: $output);
	}//end testAFailingSwitchOffIsLogged()

	/**
	 * Without a configured trigger schema the step warns and reads nothing.
	 *
	 * @return void
	 */
	public function testWithoutATriggerSchemaNothingIsRead(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => (['register' => 'dossiq'][$key] ?? ''));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$output->expects($this->never())->method('info');

		$step = new MoveObjectionTriggersOntoRemedyTerms(
			settingsService: $settings,
			terms: $this->createMock(originalClassName: TermServiceInterface::class),
			remedies: $this->createMock(originalClassName: CaseRemedy::class),
			decisions: $this->createMock(originalClassName: DecisionDocumentRepository::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		$step->run(output: $output);
	}//end testWithoutATriggerSchemaNothingIsRead()
}//end class
