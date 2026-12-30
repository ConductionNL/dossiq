<?php

/**
 * Dossiq MoveObjectionTriggersOntoRemedyTerms test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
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

/**
 * Active triggers are handed over and switched off; one that cannot be bound is listed and left on.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
#[CoversClass(\OCA\Dossiq\Repair\MoveObjectionTriggersOntoRemedyTerms::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\ObjectionTriggerRebind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class MoveObjectionTriggersOntoRemedyTermsTest extends TestCase {
	/**
	 * Two triggers bind, one is reported and stays active.
	 *
	 * @return void
	 */
	public function testTriggersAreHandedOverAndTheRestListed(): void {
		$objects = new class {
			/**
			 * The filters of the last search.
			 *
			 * @var array<string, mixed>
			 */
			public array $filters = [];

			/**
			 * The patches written, as [id, data].
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $patched = [];

			/**
			 * Search by slug.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->filters = $filters;
				return [
					['id' => 'trg-1', 'decisionId' => 'dec-1', 'announcementDate' => '2027-03-01'],
					['id' => 'trg-2', 'decisionId' => 'dec-2', 'announcementDate' => '2027-03-01'],
					['id' => 'trg-3', 'decisionId' => 'dec-3', 'announcementDate' => '2027-03-01'],
				];
			}

			/**
			 * Record a patch.
			 *
			 * @param object $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(object $patch): array {
				$this->patched[] = [$patch->objectId, $patch->data];
				return [];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'bezwaar_trigger_schema' => 'bezwaarTrigger'][$key] ?? '');

		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturnCallback(
			static fn (string $caseId): array => ($caseId === 'case-2') ? [['kind' => 'remedy', 'decision' => 'dec-2']] : []
		);
		$decisions = $this->createMock(DecisionDocumentRepository::class);
		$decisions->method('find')->willReturnCallback(static fn (string $id): array => ['id' => $id, 'caseId' => 'case-' . substr($id, -1)]);
		$remedies = $this->createMock(CaseRemedy::class);
		$remedies->method('bindTerm')->willReturnCallback(static fn (string $caseId): ?array => ($caseId === 'case-3') ? null : ['id' => 'ti']);

		$infos = [];
		$warnings = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$infos): void {
			$infos[] = $line;
		});
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});

		$step = new MoveObjectionTriggersOntoRemedyTerms(
			settingsService: $settings,
			terms: $terms,
			remedies: $remedies,
			decisions: $decisions,
			logger: $this->createMock(LoggerInterface::class),
		);
		$step->run(output: $output);

		$this->assertSame(['archiveTriggerActive' => true, '_limit' => 1000], $objects->filters);
		$this->assertSame([['trg-1', ['archiveTriggerActive' => false]], ['trg-2', ['archiveTriggerActive' => false]]], $objects->patched);
		$this->assertSame(['Remedy terms: 1 bound, 1 already bound, 1 triggers left on their own timer.'], $infos);
		$this->assertSame(['Objection-period trigger trg-3 (decision dec-3) could not be bound and keeps its own timer.'], $warnings);
		$this->assertSame('Move active objection-period triggers onto the remedy term of their decision', $step->getName());
	}//end testTriggersAreHandedOverAndTheRestListed()

	/**
	 * Without the trigger schema it warns and reads nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheSchemaItSkips(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn(new \stdClass());
		$settings->method('getConfigValue')->willReturn('');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');

		(new MoveObjectionTriggersOntoRemedyTerms(
			settingsService: $settings,
			terms: $this->createMock(TermServiceInterface::class),
			remedies: $this->createMock(CaseRemedy::class),
			decisions: $this->createMock(DecisionDocumentRepository::class),
			logger: $this->createMock(LoggerInterface::class),
		))->run(output: $output);
	}//end testWithoutTheSchemaItSkips()
}//end class
