<?php

/**
 * Unit tests for FindingRecorder.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Finding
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

namespace OCA\Dossiq\Tests\Unit\Service\Finding;

use DateTime;
use InvalidArgumentException;
use OCA\Dossiq\Service\Finding\FindingRecorder;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A finding is its own record on the case, with a verdict its case type declares.
 *
 * @covers \OCA\Dossiq\Service\Finding\FindingRecorder
 * @uses   \OCA\Dossiq\Service\Support\CaseRegisterReads
 */
class FindingRecorderTest extends TestCase {

	/**
	 * Fake ObjectService: a case, its type, the stored findings and the saves.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The language the reader reads in.
	 *
	 * @var string
	 */
	private string $language = 'en';

	/**
	 * Build the fake register: case `case-1` of a complaint type with three verdicts.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new class {
			/** @var array<string, array<string, mixed>> */
			public array $byId = [];

			/** @var list<array<string, mixed>> */
			public array $findings = [];

			/** @var list<array{object: array<string, mixed>, options: ObjectSaveOptions}> */
			public array $saves = [];

			/** @var list<array<string, mixed>> */
			public array $searches = [];

			/**
			 * Stand-in for find().
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, mixed $options = null): ?array {
				return $this->byId[$id] ?? null;
			}

			/**
			 * Stand-in for saveObject().
			 *
			 * @param array             $object  The object.
			 * @param ObjectSaveOptions $options The options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, ObjectSaveOptions $options): array {
				$this->saves[] = ['object' => $object, 'options' => $options];
				return ['id' => 'finding-' . count($this->saves)] + $object;
			}

			/**
			 * Stand-in for searchObjectsBySlug().
			 *
			 * @param string $register The register slug.
			 * @param string $schema   The schema slug.
			 * @param array  $filters  The filters.
			 *
			 * @return array
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->searches[] = ['register' => $register, 'schema' => $schema, 'filters' => $filters];
				return $this->findings;
			}
		};
		$this->objects->byId = [
			'case-1' => ['id' => 'case-1', 'caseType' => 'type-1'],
			'type-1' => [
				'id' => 'type-1',
				'findingVerdicts' => [
					['key' => 'upheld', 'label' => ['nl' => 'Gegrond', 'en' => 'Upheld'], 'hint' => ['nl' => 'De klacht klopt.', 'en' => 'The complaint is right.']],
					['key' => 'dismissed', 'label' => ['nl' => 'Ongegrond'], 'hint' => 'Leg uit waarom.'],
					['key' => 'withdrawn'],
					'not a verdict',
				],
			],
		];
	}

	/**
	 * The recorder over the fake register.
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
		$l10n->method('findLanguage')->willReturnCallback(fn (): string => $this->language);

		return new FindingRecorder(settingsService: $settings, timeFactory: $time, l10nFactory: $l10n);
	}

	/**
	 * A declared verdict is stored as its own record on the case, with its label in the reader's language.
	 *
	 * @return void
	 */
	public function testADeclaredVerdictIsStoredAsItsOwnRecordOnTheCase(): void {
		$stored = $this->recorder()->record(caseId: 'case-1', verdict: ' upheld ', motivation: '  The letter was late. ', recordedBy: 'jan');

		$this->assertCount(expectedCount: 1, haystack: $this->objects->saves);
		$this->assertSame(
			expected: [
				'case' => 'case-1',
				'verdict' => 'upheld',
				'verdictLabel' => 'Upheld',
				'motivation' => 'The letter was late.',
				'recordedBy' => 'jan',
				'recordedAt' => '2026-11-30T09:15:00+00:00',
			],
			actual: $this->objects->saves[0]['object']
		);
		$this->assertSame(expected: 'dossiq', actual: $this->objects->saves[0]['options']->target->register);
		$this->assertSame(expected: FindingRecorder::SCHEMA, actual: $this->objects->saves[0]['options']->target->schema);
		$this->assertNull(actual: $this->objects->saves[0]['options']->uuid, message: 'a finding is a new record, never an edit of an earlier one');
		$this->assertSame(expected: 'finding-1', actual: $stored['id']);
	}

	/**
	 * A label falls back to Dutch, then to the key.
	 *
	 * @return void
	 */
	public function testALabelFallsBackToDutchThenToTheKey(): void {
		$recorder = $this->recorder();
		$recorder->record(caseId: 'case-1', verdict: 'dismissed', motivation: 'No ground.', recordedBy: 'jan');
		$recorder->record(caseId: 'case-1', verdict: 'withdrawn', motivation: 'Withdrawn by phone.', recordedBy: 'jan');

		$this->assertSame(expected: 'Ongegrond', actual: $this->objects->saves[0]['object']['verdictLabel']);
		$this->assertSame(expected: 'withdrawn', actual: $this->objects->saves[1]['object']['verdictLabel']);
	}

	/**
	 * A verdict the case type does not declare is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUndeclaredVerdictIsRefused(): void {
		try {
			$this->recorder()->record(caseId: 'case-1', verdict: 'partly-upheld', motivation: 'Half of it.', recordedBy: 'jan');
			$this->fail(message: 'An undeclared verdict must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(expected: 'Choose one of the verdicts this case type offers.', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->objects->saves);
	}

	/**
	 * A case type that declares no verdicts refuses every verdict.
	 *
	 * @return void
	 */
	public function testACaseTypeWithoutVerdictsRefusesAFinding(): void {
		$this->objects->byId['case-2'] = ['id' => 'case-2'];

		$this->expectException(exception: InvalidArgumentException::class);
		$this->recorder()->record(caseId: 'case-2', verdict: 'upheld', motivation: 'Upheld.', recordedBy: 'jan');
	}

	/**
	 * An empty motivation is refused before the case is read.
	 *
	 * @return void
	 */
	public function testAnEmptyMotivationIsRefused(): void {
		$this->expectExceptionMessage(message: 'Write the motivation for the verdict.');
		$this->recorder()->record(caseId: 'case-1', verdict: 'upheld', motivation: '   ', recordedBy: 'jan');
	}

	/**
	 * A case that cannot be read throws.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseThrows(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->recorder()->record(caseId: 'missing', verdict: 'upheld', motivation: 'Upheld.', recordedBy: 'jan');
	}

	/**
	 * The read names the type's verdicts with their hints as the reader reads them and the case's findings, newest first.
	 *
	 * @return void
	 */
	public function testTheReadGivesTheVerdictsAndTheFindingsNewestFirst(): void {
		$this->language          = 'nl_NL';
		$this->objects->findings = [
			['id' => 'f-1', 'verdict' => 'dismissed', 'recordedAt' => '2026-11-01T10:00:00+00:00'],
			['id' => 'f-2', 'verdict' => 'upheld', 'recordedAt' => '2026-11-20T10:00:00+00:00'],
		];

		$read = $this->recorder()->findingsFor(caseId: 'case-1');

		$this->assertSame(
			expected: [
				['key' => 'upheld', 'label' => 'Gegrond', 'hint' => 'De klacht klopt.'],
				['key' => 'dismissed', 'label' => 'Ongegrond', 'hint' => 'Leg uit waarom.'],
				['key' => 'withdrawn', 'label' => 'withdrawn', 'hint' => ''],
			],
			actual: $read['verdicts']
		);
		$this->assertSame(expected: ['f-2', 'f-1'], actual: array_column($read['findings'], 'id'));
		$this->assertSame(
			expected: ['register' => 'dossiq', 'schema' => 'finding', 'filters' => ['case' => 'case-1']],
			actual: $this->objects->searches[0]
		);
	}
}
