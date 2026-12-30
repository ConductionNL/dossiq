<?php

/**
 * Dossiq MoveOwnDeadlineClocksOntoTerms test.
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

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\MoveOwnDeadlineClocksOntoTerms;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermKind;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Open cases that counted their own deadline move onto their statutory term, and the lead settings retire.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */
#[CoversClass(\OCA\Dossiq\Repair\MoveOwnDeadlineClocksOntoTerms::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\CaseClockRebind::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\CaseTimerSweep::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\CaseTimerSweeper::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferencedUuid::class)]
#[UsesClass(\OCA\Dossiq\Service\TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
final class MoveOwnDeadlineClocksOntoTermsTest extends TestCase {
	/**
	 * Open DSO cases are bound, kept or listed, and an administrator's own lead is reported as rungs.
	 *
	 * @return void
	 */
	public function testOpenCasesAreMovedAndTheLeadsRetire(): void {
		$filters = null;
		$objects = new class ($filters) {
			/**
			 * Build the store.
			 *
			 * @param array<string, mixed>|null $filters Receives the filters.
			 */
			public function __construct(public ?array &$filters) {
			}

			/**
			 * Search by slug, recording the filters.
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
					['id' => 'case-1', 'identifier' => '2027-0001', 'caseType' => 'ct', 'deadlineDate' => '2027-04-01'],
					['id' => 'case-2', 'identifier' => '2027-0002', 'caseType' => 'ct'],
				];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '');

		$terms = $this->createMock(TermServiceInterface::class);
		$terms->method('instancesForCase')->willReturnCallback(
			static fn (string $caseId): array => ($caseId === 'case-2') ? [['kind' => TermKind::STATUTORY]] : []
		);
		$terms->method('createTermijnInstance')->willReturn(['id' => 'inst-1', 'endDateCurrent' => '2027-04-27']);
		$slugs = $this->createMock(CaseTypeSlugResolverInterface::class);
		$slugs->method('toSlug')->willReturn('omgevingsvergunning');
		$intake = $this->createMock(IntakeTermStartInterface::class);
		$intake->method('termStartFor')->willReturn(new DateTimeImmutable('2027-03-02'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($key === 'dso_deadline_warning_weeks_warning') ? '20' : $default
		);
		$deleted = [];
		$appConfig->method('deleteKey')->willReturnCallback(
			static function (string $app, string $key) use (&$deleted): void {
				$deleted[] = $key;
			}
		);

		$infos = [];
		$warnings = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $line) use (&$infos): void {
			$infos[] = $line;
		});
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});

		$step = new MoveOwnDeadlineClocksOntoTerms(
			settingsService: $settings,
			terms: $terms,
			resolution: $this->createMock(TermResolutionInterface::class),
			slugs: $slugs,
			intake: $intake,
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
		$step->run(output: $output);

		$this->assertSame(['dsoStatus' => ['submitted', 'in_handling'], '_limit' => 1000], $objects->filters);
		$this->assertSame(
			[
				'Case 2027-0001: deadline 2027-04-01 is now 2027-04-27.',
				'Statutory terms: 1 bound, 1 already bound, 0 without a term definition, 1 dates moved.',
			],
			$infos
		);
		$this->assertSame(['dso_deadline_warning_weeks_warning', 'dso_deadline_warning_weeks_critical'], $deleted);
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('[28, 7, 0]', $warnings[0]);
		$this->assertSame('Move open cases that counted their own deadline onto their statutory term', $step->getName());
	}//end testOpenCasesAreMovedAndTheLeadsRetire()

	/**
	 * A case that binds no statutory term is named in a warning, and a lead
	 * set to zero or below counts as the default, so no lead warning follows.
	 *
	 * @return void
	 */
	public function testAnUnboundCaseIsWarnedAndANonPositiveLeadIsTheDefault(): void {
		$objects = new class {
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
				return [['identifier' => '2027-0009', 'caseType' => 'ct']];
			}
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getOpenRegisterClass')->willReturn(null);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '');

		$terms = $this->createMock(TermServiceInterface::class);
		$terms->expects($this->never())->method('createTermijnInstance');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($key === 'dso_deadline_warning_weeks_warning') ? '0' : '-2'
		);

		$warnings = [];
		$output = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});

		(new MoveOwnDeadlineClocksOntoTerms(
			settingsService: $settings,
			terms: $terms,
			resolution: $this->createMock(TermResolutionInterface::class),
			slugs: $this->createMock(CaseTypeSlugResolverInterface::class),
			intake: $this->createMock(IntakeTermStartInterface::class),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		))->run(output: $output);

		$this->assertSame(['Case 2027-0009: its case type declares no statutory term, so none was bound.'], $warnings);
	}//end testAnUnboundCaseIsWarnedAndANonPositiveLeadIsTheDefault()

	/**
	 * Without OpenRegister it warns and touches neither cases nor settings.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItSkips(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('deleteKey');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');

		(new MoveOwnDeadlineClocksOntoTerms(
			settingsService: $settings,
			terms: $this->createMock(TermServiceInterface::class),
			resolution: $this->createMock(TermResolutionInterface::class),
			slugs: $this->createMock(CaseTypeSlugResolverInterface::class),
			intake: $this->createMock(IntakeTermStartInterface::class),
			appConfig: $appConfig,
			logger: $this->createMock(LoggerInterface::class),
		))->run(output: $output);
	}//end testWithoutOpenRegisterItSkips()
}//end class
