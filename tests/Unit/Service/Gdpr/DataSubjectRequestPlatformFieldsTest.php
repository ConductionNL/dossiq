<?php

/**
 * The platform's own facts are saved onto the case as a system operation.
 *
 * The erasure and export fields are `readOnly` on the case schema, and
 * OpenRegister refuses a readOnly property outside a system operation, so a
 * plain save of a preview answered 500 and stored nothing. Inside OpenRegister
 * the save runs through its SystemOperationContext; without it (a unit run)
 * the save is plain.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Gdpr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/avg-processing-surface/spec.md#requirement-an-erasure-runs-only-after-a-second-person-approves-it-req-avg-dsr-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Gdpr;

use OCA\Dossiq\Service\Gdpr\DataSubjectRequestCase;
use OCA\Dossiq\Service\Gdpr\PlatformDataSubjectRights;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCA\Dossiq\Service\Transitions\FourEyesRule;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Where the preview's save runs.
 */
class DataSubjectRequestPlatformFieldsTest extends TestCase {

	/**
	 * Whether the system context was active when each save ran.
	 *
	 * @var list<bool>
	 */
	private array $savedInside = [];

	/**
	 * Inside OpenRegister the preview's save runs as a system operation.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testInsideOpenRegisterThePreviewIsSavedAsTheSystem(): void {
		self::defineSystemOperationContext();

		$this->requests()->preview(caseId: 'c1');

		self::assertSame(expected: [true], actual: $this->savedInside);
		self::assertSame(expected: 1, actual: \OCA\OpenRegister\Service\SystemOperationContext::$runs);
	}//end testInsideOpenRegisterThePreviewIsSavedAsTheSystem()

	/**
	 * Without OpenRegister's context class the preview is saved plainly.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutTheContextThePreviewIsSavedPlainly(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');

		$this->requests()->preview(caseId: 'c1');

		self::assertSame(expected: [false], actual: $this->savedInside);
	}//end testWithoutTheContextThePreviewIsSavedPlainly()

	/**
	 * The service over doubles, recording where each save ran.
	 *
	 * @return DataSubjectRequestCase
	 */
	private function requests(): DataSubjectRequestCase {
		$platform = $this->createMock(originalClassName: PlatformDataSubjectRights::class);
		$platform->method('previewErasure')->willReturn(['uuid' => 'p1', 'digest' => 'abc123', 'report' => ['counts' => []]]);

		$cases = $this->createMock(originalClassName: CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(
			['id' => 'c1', 'dataSubjectRequestType' => 'verwijdering', 'dataSubject' => 'a@b.nl']
		);
		$cases->method('saveCase')->willReturnCallback(
			function (array $case): array {
				$context = 'OCA\\OpenRegister\\Service\\SystemOperationContext';
				$this->savedInside[] = class_exists($context) === true && $context::$active === true;

				return $case;
			}
		);

		return new DataSubjectRequestCase(
			platform: $platform,
			cases: $cases,
			fourEyes: new FourEyesRule(),
			timeline: $this->createMock(originalClassName: CaseTimeline::class),
		);
	}//end requests()

	/**
	 * Define a stand-in for OpenRegister's SystemOperationContext.
	 *
	 * @return void
	 */
	private static function defineSystemOperationContext(): void {
		self::assertFalse(condition: class_exists('OCA\\OpenRegister\\Service\\SystemOperationContext'), message: 'this process must start without it');
		eval(
			'namespace OCA\\OpenRegister\\Service;'
			. 'final class SystemOperationContext {'
			. 'public static int $runs = 0;'
			. 'public static bool $active = false;'
			. 'public static function run(callable $write): mixed {'
			. 'self::$runs++; self::$active = true;'
			. 'try { return $write(); } finally { self::$active = false; } } }'
		);
	}//end defineSystemOperationContext()
}//end class
