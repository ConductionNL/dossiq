<?php

/**
 * FindingRecorder label and empty-store coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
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
 * @spec openspec/specs/case-type-header-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use DateTime;
use OCA\Dossiq\Service\Finding\FindingRecorder;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Verdict labels written as plain text or in another language, and a register that stores nothing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Finding\FindingRecorder::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRegisterReads::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class FindingRecorderCoverageTest extends TestCase {

	/**
	 * The store double.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * Set up a case whose type declares a plain and a German-only label.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/**
			 * Rows by id.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $byId = [];

			/**
			 * Whether a save answers nothing.
			 *
			 * @var boolean
			 */
			public bool $storeNothing = false;

			/**
			 * Find.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed $options = null): ?array {
				return ($this->byId[$id] ?? null);
			}//end find()

			/**
			 * Save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): ?array {
				if ($this->storeNothing === true) {
					return null;
				}

				return ['id' => 'finding-1'] + $object;
			}//end saveObject()

			/**
			 * Search.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				return [];
			}//end searchObjectsBySlug()
		};
		$this->objects->byId = [
			'case-1' => ['id' => 'case-1', 'caseType' => 'type-1'],
			'type-1' => [
				'id'              => 'type-1',
				'findingVerdicts' => [
					['key' => 'upheld', 'label' => 'Upheld as written'],
					['key' => 'dismissed', 'label' => ['de' => 'Unbegründet']],
				],
			],
		];
	}//end setUp()

	/**
	 * The recorder for an English reader.
	 *
	 * @return FindingRecorder
	 */
	private function recorder(): FindingRecorder {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnMap([['case_schema', '', 'case'], ['case_type_schema', '', 'caseType']]);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-11-30T09:15:00+00:00'));
		$l10n = $this->createMock(originalClassName: IFactory::class);
		$l10n->method('findLanguage')->willReturn('en_GB');

		return new FindingRecorder(settingsService: $settings, timeFactory: $time, l10nFactory: $l10n);
	}//end recorder()

	/**
	 * A plain label is used as is; a label only in another language falls back to the first one written.
	 *
	 * @return void
	 */
	public function testPlainAndForeignLabels(): void {
		$verdicts = $this->recorder()->findingsFor(caseId: 'case-1')['verdicts'];

		$this->assertSame(
			expected: [['key' => 'upheld', 'label' => 'Upheld as written'], ['key' => 'dismissed', 'label' => 'Unbegründet']],
			actual: $verdicts
		);
	}//end testPlainAndForeignLabels()

	/**
	 * A register that stores no finding is refused.
	 *
	 * @return void
	 */
	public function testRegisterStoringNothingIsRefused(): void {
		$this->objects->storeNothing = true;

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The register stored no finding.');
		$this->recorder()->record(caseId: 'case-1', verdict: 'upheld', motivation: 'Late letter.', recordedBy: 'jan');
	}//end testRegisterStoringNothingIsRefused()
}//end class
