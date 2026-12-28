<?php

/**
 * CaseTypeReader reads a status type as stored where it needs every language, and rendered everywhere else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\CaseTypeReader;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[CoversClass(\OCA\Dossiq\Service\Transitions\CaseTypeReader::class)]
final class CaseTypeReaderViewTest extends TestCase {

	/**
	 * The public labels and descriptions read the stored row; the final-status check reads it rendered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testThePublicTextsReadTheStoredRowAndTheRestTheRenderedOne(): void {
		$objects = new class {
			/**
			 * The render option of every read, in order.
			 *
			 * @var list<bool|null>
			 */
			public array $renders = [];

			/**
			 * Record the read and answer a status type with a public label in two languages.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The options.
			 * @param bool                   $_rbac         Unused.
			 * @param bool                   $_multitenancy Unused.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true): array {
				$this->renders[] = $options?->render;

				return [
					'id'                => $id,
					'isFinal'           => true,
					'publicLabel'       => ['nl' => 'Ontvangen', 'en' => 'Received'],
					'publicDescription' => ['nl' => 'We hebben het.', 'en' => 'We have it.'],
				];
			}//end find()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objects);
		$settings->method('getConfigValue')->willReturnCallback(
			callback: static fn (string $key): string => ['register' => '5', 'status_type_schema' => '12'][$key] ?? ''
		);
		$reader = new CaseTypeReader(settingsService: $settings);

		$this->assertSame(expected: ['nl' => 'Ontvangen', 'en' => 'Received'], actual: $reader->statusPublicLabels(statusTypeId: 'st-1'));
		$this->assertSame(expected: ['nl' => 'We hebben het.', 'en' => 'We have it.'], actual: $reader->statusPublicDescriptions(statusTypeId: 'st-1'));
		$this->assertTrue(condition: $reader->isFinalStatus(statusTypeId: 'st-1'));

		$this->assertSame(expected: [false, false, true], actual: $objects->renders);
	}//end testThePublicTextsReadTheStoredRowAndTheRestTheRenderedOne()

	/**
	 * Without a public label the status name's languages are the labels; a one-language name gives none.
	 *
	 * @return void
	 */
	public function testWithoutAPublicLabelTheNameGivesTheLabels(): void {
		$objects = new class {
			/**
			 * Answer a status type without a public label, named per language or in one.
			 *
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       The options.
			 * @param bool                   $_rbac         Unused.
			 * @param bool                   $_multitenancy Unused.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true): array {
				return [
					'id'   => $id,
					'name' => ($id === 'st-map' ? ['nl' => ' In behandeling ', 'en' => 'In progress', 'de' => ''] : 'In behandeling'),
				];
			}//end find()
		};

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objects);
		$settings->method('getConfigValue')->willReturnCallback(
			callback: static fn (string $key): string => ['register' => '5', 'status_type_schema' => '12'][$key] ?? ''
		);
		$reader = new CaseTypeReader(settingsService: $settings);

		$this->assertSame(expected: ['nl' => 'In behandeling', 'en' => 'In progress'], actual: $reader->statusPublicLabels(statusTypeId: 'st-map'));
		$this->assertSame(expected: [], actual: $reader->statusPublicLabels(statusTypeId: 'st-plain'));
	}//end testWithoutAPublicLabelTheNameGivesTheLabels()
}//end class
