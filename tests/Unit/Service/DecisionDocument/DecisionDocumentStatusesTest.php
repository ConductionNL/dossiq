<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-document/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use InvalidArgumentException;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A kind's status configuration: what it refuses, and how stored and generic statuses map.
 */
#[CoversClass(DecisionDocumentStatuses::class)]
class DecisionDocumentStatusesTest extends TestCase {

	/**
	 * Configurations that are refused, with the words their refusal carries.
	 *
	 * @return array<string, array{0: array<int, string>, 1: array<string, string>, 2: array<string, string>, 3: string}>
	 */
	public static function refused(): array {
		return [
			'renames an unknown status' => [['sent'], ['posted' => 'verzonden'], [], 'renames a status'],
			'two statuses to one name' => [['sent'], ['sent' => 'af', 'archived' => 'af'], [], 'renames a status'],
			'freezes at an unknown status' => [['posted'], [], [], 'freezes at a status'],
			'freezes at nothing' => [[], [], [], 'freezes at a status'],
			'alias acts as no status' => [['sent'], [], ['verstuurd' => 'posted'], 'status alias'],
			'alias is a status itself' => [['sent'], [], ['draft' => 'sent'], 'status alias'],
			'alias is a stored name' => [['sent'], ['sent' => 'verzonden'], ['verzonden' => 'sent'], 'status alias'],
		];
	}//end refused()

	/**
	 * A malformed configuration is refused, naming the kind.
	 *
	 * @param array<int, string>    $frozen   The frozen statuses.
	 * @param array<string, string> $names    The renames.
	 * @param array<string, string> $aliases  The aliases.
	 * @param string                $sentence Words the refusal carries.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testAMalformedConfigurationIsRefused(array $frozen, array $names, array $aliases, string $sentence): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Decision document beschikking ');
		$this->expectExceptionMessage($sentence);

		new DecisionDocumentStatuses(kind: 'beschikking', frozen: $frozen, names: $names, aliases: $aliases);
	}//end testAMalformedConfigurationIsRefused()

	/**
	 * Renamed, aliased and plain statuses map both ways.
	 *
	 * @return void
	 */
	public function testStoredAndGenericStatusesMap(): void {
		$statuses = new DecisionDocumentStatuses(
			kind: 'beschikking',
			frozen: ['signed', 'sent'],
			names: ['sent' => 'verzonden'],
			aliases: ['verstuurd' => 'sent']
		);

		$this->assertSame(['signed', 'sent'], $statuses->frozen);
		$this->assertSame('verzonden', $statuses->stored('sent'));
		$this->assertSame('draft', $statuses->stored('draft'));
		$this->assertSame('sent', $statuses->generic('verzonden'));
		$this->assertSame('sent', $statuses->generic('verstuurd'));
		$this->assertSame('draft', $statuses->generic('draft'));
	}//end testStoredAndGenericStatusesMap()
}//end class
