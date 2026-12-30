<?php

/**
 * The beschikking lifecycle resolves its schemas.
 *
 * A save resolves its schema through an appconfig key. The key exists only when
 * the register declares the schema, the slug map names its key and the settings
 * allowlist carries that key. This pins the three links for every schema the
 * lifecycle saves, so none of them fails with a not-configured error.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Settings\SchemaSlugMap::class)]
class BeschikkingLifecycleSchemasResolveTest extends TestCase {
	/**
	 * The schemas a beschikking, its log entry and a mandate arrangement are saved under.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function lifecycleSchemas(): array {
		return [
			'beschikking' => ['beschikking', 'beschikking_schema'],
			'state machine log entry' => ['stateMachineLog', 'state_machine_log_schema'],
			'mandate arrangement' => ['mandateArrangement', 'mandaat_regeling_schema'],
		];
	}

	/**
	 * Every lifecycle schema is declared, mapped to its key and allowed by the settings.
	 *
	 * @param string $slug Register schema slug.
	 * @param string $key  Appconfig key the save resolves.
	 *
	 * @return void
	 */
	#[DataProvider('lifecycleSchemas')]
	public function testTheSchemaIsDeclaredMappedAndAllowed(string $slug, string $key): void {
		$register = json_decode(
			(string) file_get_contents(__DIR__ . '/../../../../lib/Settings/register.d/30-beschikking.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		self::assertArrayHasKey($slug, $register['components']['schemas']);
		self::assertSame($key, SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug] ?? null);
		self::assertContains($key, ConfigKeys::ALL);
	}
}
