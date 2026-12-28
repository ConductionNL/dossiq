<?php

/**
 * ExtensionLimits ceiling-from-definition tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/termijn-pause-extension/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DeadlineExtensionService;
use OCA\Dossiq\Service\ExtensionLimits;
use OCA\Dossiq\Service\ExtensionRun;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The ceiling of extensions, read from the TermService's cached definition.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ExtensionLimits::class)]
#[UsesClass(\OCA\Dossiq\Service\ExtensionRun::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class ExtensionLimitsCoverageTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * A TermService whose definition cache holds `$cache`.
	 *
	 * @param mixed $cache The cached definitions.
	 *
	 * @return TermService
	 */
	private function termServiceWith(mixed $cache): TermService {
		return new class($cache) extends TermService {

			/**
			 * The cached definitions.
			 *
			 * @var mixed
			 */
			public mixed $definitieCache;

			/**
			 * Constructor.
			 *
			 * @param mixed $cache The cached definitions.
			 */
			public function __construct(mixed $cache) {
				$this->definitieCache = $cache;
			}//end __construct()
		};
	}//end termServiceWith()

	/**
	 * The checks over `$termService`.
	 *
	 * @param TermService $termService The term service.
	 *
	 * @return ExtensionLimits
	 */
	private function limits(TermService $termService): ExtensionLimits {
		return new ExtensionLimits(termService: $termService, dates: $this->caseDates());
	}//end limits()

	/**
	 * A standard extension of a term on definition `def-1` that had `$extensions` already.
	 *
	 * @param int $extensions The extensions already consumed.
	 *
	 * @return ExtensionRun
	 */
	private function extension(int $extensions): ExtensionRun {
		$run = new ExtensionRun(termInstanceId: 'term-1', mode: DeadlineExtensionService::MODE_STANDARD);
		$run->instance = [
			'endDateCurrent' => '2027-03-01',
			'countExtensions' => $extensions,
			'deadlineDefinition' => 'def-1',
		];
		$run->newEndDate = '2027-03-08';
		$run->requestedEndDate = '2027-03-08';

		return $run;
	}//end extension()

	/**
	 * The cached definition's countExtensions raises the ceiling and still holds at that count.
	 *
	 * @return void
	 */
	public function testTheCachedDefinitionSetsTheCeiling(): void {
		$termService = $this->termServiceWith(cache:
			[
				'not-a-row',
				['id' => 'def-0', 'countExtensions' => 9],
				['id' => 'def-1', 'countExtensions' => 3],
			]
		);

		$run = $this->extension(extensions: 2);
		$this->limits(termService: $termService)->assertAllowed(run: $run);
		$this->assertSame(expected: 7, actual: $run->daysImpact);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'maximum aantal verlengingen al verbruikt (3)');
		$this->limits(termService: $termService)->assertAllowed(run: $this->extension(extensions: 3));
	}//end testTheCachedDefinitionSetsTheCeiling()

	/**
	 * A cached definition without countExtensions allows the AWB default of one.
	 *
	 * @return void
	 */
	public function testADefinitionWithoutACountAllowsOne(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'maximum aantal verlengingen al verbruikt (1)');
		$this->limits(termService: $this->termServiceWith(cache: [['id' => 'def-1']]))
			->assertAllowed(run: $this->extension(extensions: 1));
	}//end testADefinitionWithoutACountAllowsOne()

	/**
	 * A definition missing from the cache falls back to one extension.
	 *
	 * @return void
	 */
	public function testAnUncachedDefinitionFallsBackToOne(): void {
		$termService = $this->termServiceWith(cache: [['id' => 'other', 'countExtensions' => 5]]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'maximum aantal verlengingen al verbruikt (1)');
		$this->limits(termService: $termService)->assertAllowed(run: $this->extension(extensions: 1));
	}//end testAnUncachedDefinitionFallsBackToOne()

	/**
	 * A cache that cannot be read is treated as no definition, and the ceiling is one.
	 *
	 * @return void
	 */
	public function testAnUnreadableCacheFallsBackToOne(): void {
		$termService = new class() extends TermService {

			/**
			 * Never initialised, so reading it throws.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			private array $definitieCache;

			/**
			 * Constructor.
			 */
			public function __construct() {
			}//end __construct()
		};

		$allowed = $this->extension(extensions: 0);
		$this->limits(termService: $termService)->assertAllowed(run: $allowed);
		$this->assertSame(expected: 7, actual: $allowed->daysImpact);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'maximum aantal verlengingen al verbruikt (1)');
		$this->limits(termService: $termService)->assertAllowed(run: $this->extension(extensions: 1));
	}//end testAnUnreadableCacheFallsBackToOne()
	/**
	 * A TermService without a definition cache, or with one that is not a list, leaves the ceiling at one.
	 *
	 * @return void
	 */
	public function testNoUsableCacheLeavesTheCeilingAtOne(): void {
		foreach ([$this->createMock(originalClassName: TermService::class), $this->termServiceWith(cache: 'not-a-list')] as $termService) {
			try {
				$this->limits(termService: $termService)->assertAllowed(run: $this->extension(extensions: 1));
				$this->fail(message: 'A second extension passed the default ceiling.');
			} catch (RuntimeException $refused) {
				$this->assertStringContainsString(needle: 'verbruikt (1)', haystack: $refused->getMessage());
			}
		}
	}//end testNoUsableCacheLeavesTheCeilingAtOne()
}//end class
