<?php

/**
 * Structural guard: the operator runbook names only signals the code emits.
 *
 * Ending a tenancy is a status change, so the runbook must not mention a tenant
 * deletion event or a delete-and-archive operation that no code has.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-isolation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The supplier deployment runbook.
 *
 * @coversNothing
 */
class TenantRunbookNamesOnlyRealSignalsTest extends TestCase {
	/**
	 * The runbook the scenario names.
	 *
	 * @var string
	 */
	private const RUNBOOK = __DIR__.'/../../../docs/leverancier-zaakportaal/deployment.md';

	/**
	 * The runbook mentions neither a tenant-deleted signal nor an archive-and-delete operation.
	 *
	 * @spec openspec/specs/tenant-isolation/spec.md#scenario-the-runbook-names-only-real-signals
	 *
	 * @return void
	 */
	public function testTheRunbookNamesNoSignalNoCodeEmits(): void {
		$text = file_get_contents(filename: self::RUNBOOK);
		$this->assertIsString(actual: $text, message: 'the runbook must be readable, or this test proves nothing');
		$this->assertGreaterThan(expected: 200, actual: strlen(string: $text));
		$this->assertStringNotContainsString(needle: 'TENANT_SCHEMA_DELETED', haystack: $text);
		$this->assertStringNotContainsString(needle: 'archiveAndDelete', haystack: $text);
	}//end testTheRunbookNamesNoSignalNoCodeEmits()
}//end class
