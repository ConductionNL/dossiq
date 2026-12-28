<?php

/**
 * LhsLookupService register-path fallback tests.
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
 * @spec openspec/changes/archive/2026-06-13-vth-module/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\LhsLookupService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\LhsLookupService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class LhsLookupServiceCoverageTest extends TestCase {

	/**
	 * A register stand-in answering the given rows, or throwing when given an exception.
	 *
	 * @param array<int, mixed>|RuntimeException $answer The rows or the failure.
	 *
	 * @return object The stand-in.
	 */
	private function register(array|RuntimeException $answer): object {
		return new class($answer) {
			/**
			 * How often it was searched.
			 *
			 * @var int
			 */
			public int $searches = 0;

			/**
			 * Constructor.
			 *
			 * @param array<int, mixed>|RuntimeException $answer The rows or the failure.
			 */
			public function __construct(private readonly array|RuntimeException $answer) {
			}//end __construct()

			/**
			 * Answers the rows, or throws.
			 *
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters): array {
				$this->searches++;
				if ($this->answer instanceof RuntimeException) {
					throw $this->answer;
				}

				return $this->answer;
			}//end searchObjectsBySlug()
		};
	}//end register()

	/**
	 * The lookup over the given register and configured register slug.
	 *
	 * @param object          $register The register stand-in.
	 * @param string          $slug     The configured register.
	 * @param LoggerInterface $logger   The logger.
	 *
	 * @return LhsLookupService The lookup.
	 */
	private function lookup(object $register, string $slug, LoggerInterface $logger): LhsLookupService {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($register);
		$settings->method('getConfigValue')->with('register')->willReturn($slug);

		return new LhsLookupService(settingsService: $settings, logger: $logger);
	}//end lookup()

	/**
	 * Without a configured register the embedded table answers and nothing is searched.
	 *
	 * @return void
	 */
	public function testNoConfiguredRegisterFallsBack(): void {
		$register = $this->register(answer: [['interventionStep' => 'never']]);
		$cell     = $this->lookup(register: $register, slug: '', logger: $this->createMock(originalClassName: LoggerInterface::class))
			->lookup(behaviour: 'b', gevolg: '3');

		$this->assertSame(expected: 0, actual: $register->searches);
		$this->assertSame(expected: 'fallback', actual: $cell['source']);
		$this->assertSame(expected: 'Last onder dwangsom', actual: $cell['interventionStep']);
	}//end testNoConfiguredRegisterFallsBack()

	/**
	 * A failing register search is logged as a warning and the embedded table answers.
	 *
	 * @return void
	 */
	public function testFailingSearchIsLoggedAndFallsBack(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'LHS matrix lookup from register failed, using fallback: register down',
			['app' => 'dossiq']
		);

		$cell = $this->lookup(register: $this->register(answer: new RuntimeException('register down')), slug: 'dossiq', logger: $logger)
			->lookup(behaviour: 'A', gevolg: '1');

		$this->assertSame(expected: 'fallback', actual: $cell['source']);
		$this->assertSame(expected: 'Aanspreken / informeren', actual: $cell['interventionStep']);
	}//end testFailingSearchIsLoggedAndFallsBack()

	/**
	 * An empty search falls back to the embedded table.
	 *
	 * @return void
	 */
	public function testEmptySearchFallsBack(): void {
		$register = $this->register(answer: []);
		$cell     = $this->lookup(register: $register, slug: 'dossiq', logger: $this->createMock(originalClassName: LoggerInterface::class))
			->lookup(behaviour: 'D', gevolg: '4');

		$this->assertSame(expected: 1, actual: $register->searches);
		$this->assertSame(expected: 'fallback', actual: $cell['source']);
	}//end testEmptySearchFallsBack()

	/**
	 * A register row is answered, marked as read from the register.
	 *
	 * @return void
	 */
	public function testRegisterRowIsMarked(): void {
		$cell = $this->lookup(
			register: $this->register(answer: [['interventionStep' => 'Gesprek']]),
			slug: 'dossiq',
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		)->lookup(behaviour: 'C', gevolg: '2');

		$this->assertSame(expected: ['interventionStep' => 'Gesprek', 'source' => 'register'], actual: $cell);
	}//end testRegisterRowIsMarked()
}//end class
