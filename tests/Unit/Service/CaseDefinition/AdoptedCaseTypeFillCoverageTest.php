<?php

/**
 * AdoptedCaseTypeFill skip and failure tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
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
 * @spec openspec/specs/case-types/spec.md#requirement-an-adopted-case-type-gets-the-fields-it-lacks-and-keeps-the-ones-it-has-req-ct-adopt-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\AdoptedCaseTypeFill;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An adopted case type is filled only where it lacks a field, and a failed fill keeps it as it was.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\AdoptedCaseTypeFill::class)]
class AdoptedCaseTypeFillCoverageTest extends TestCase {

	/**
	 * The settings service.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The fill under test.
	 *
	 * @var AdoptedCaseTypeFill
	 */
	private AdoptedCaseTypeFill $fill;

	/**
	 * Build the fill.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(originalClassName: SettingsService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->fill = new AdoptedCaseTypeFill(settings: $this->settings, logger: $this->logger);
	}//end setUp()

	/**
	 * Identity fields and null shipped values are never offered as lacking.
	 *
	 * @return void
	 */
	public function testIdentityAndNullFieldsAreNeverLacking(): void {
		$lacked = $this->fill->lackedBy(
			shipped: ['id' => 'ct-1', 'uuid' => 'u', '@self' => [], 'note' => null, 'title' => 'Vergunning', 'days' => 56],
			stored: ['days' => null]
		);

		$this->assertSame(expected: ['title' => 'Vergunning', 'days' => 56], actual: $lacked);
	}//end testIdentityAndNullFieldsAreNeverLacking()

	/**
	 * Without an object service nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutAnObjectService(): void {
		$this->settings->method('getObjectService')->willReturn(null);

		$this->assertSame(
			expected: [],
			actual: $this->fill->write(adopted: [['id' => 'ct-1', 'fill' => ['title' => 'x'], 'row' => [], 'register' => 'r', 'schema' => 's']])
		);
	}//end testNothingIsWrittenWithoutAnObjectService()

	/**
	 * A save that throws is logged and the case type is not reported filled; a good one is.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsLoggedAndNotReported(): void {
		$objectService = new class {
			/**
			 * The ids saved.
			 *
			 * @var array<int, string>
			 */
			public array $saved = [];

			/**
			 * Save a row, refusing the broken one.
			 *
			 * @param array  $row     The row.
			 * @param object $options The options.
			 * @param bool   $_rbac   Whether RBAC applies.
			 *
			 * @return array
			 */
			public function saveObject(array $row, object $options, bool $_rbac = true): array {
				if (($row['title'] ?? '') === 'broken') {
					throw new RuntimeException('schema refused');
				}

				$this->saved[] = (string)$options->uuid;
				return $row;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'Package install: adopted case type {id} kept without the fields it lacked: {error}',
				['id' => 'ct-bad', 'error' => 'schema refused']
			);

		$filled = $this->fill->write(
			adopted: [
				['id' => 'ct-bad', 'fill' => ['title' => 'broken'], 'row' => ['title' => 'broken'], 'register' => 'r', 'schema' => 's'],
				['id' => 'ct-none', 'fill' => [], 'row' => [], 'register' => 'r', 'schema' => 's'],
				['id' => 'ct-good', 'fill' => ['title' => 'ok'], 'row' => ['title' => 'ok'], 'register' => 'r', 'schema' => 's'],
			]
		);

		$this->assertSame(expected: ['ct-good'], actual: $filled);
		$this->assertSame(expected: ['ct-good'], actual: $objectService->saved);
	}//end testAFailedSaveIsLoggedAndNotReported()
}//end class
