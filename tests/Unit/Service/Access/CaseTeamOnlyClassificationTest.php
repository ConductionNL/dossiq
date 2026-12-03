<?php

/**
 * The team-only scale is written onto the case schema's configuration, taken
 * off again when no case type is team-only, leaves every other key alone and
 * is recorded in the shipped baseline.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\CaseTeamOnlyClassification;
use OCA\Dossiq\Service\Access\CaseTeamOnlyScale;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see CaseTeamOnlyClassification}.
 */
class CaseTeamOnlyClassificationTest extends TestCase {

	/**
	 * The case types with one team-only case type.
	 */
	private const TEAM_ONLY = [
		['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => true],
		['id' => 'ct-vergunning', 'teams' => ['vergunningen'], 'teamOnly' => false],
	];

	/**
	 * The case types without one.
	 */
	private const SHARED = [
		['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => false],
	];

	/**
	 * A case schema double with a configuration.
	 *
	 * @param array<string, mixed>|null $configuration The stored configuration.
	 *
	 * @return object The schema.
	 */
	private function schema(?array $configuration): object {
		return new class ($configuration) {
			/**
			 * @param array<string, mixed>|null $configuration The stored configuration.
			 */
			public function __construct(public ?array $configuration) {
			}

			/**
			 * @return array<string, mixed>|null
			 */
			public function getConfiguration(): ?array {
				return $this->configuration;
			}

			/**
			 * @param array<string, mixed>|null $configuration The configuration.
			 */
			public function setConfiguration(?array $configuration): void {
				$this->configuration = $configuration;
			}
		};
	}//end schema()

	/**
	 * A schema mapper double counting its writes.
	 *
	 * @return object The mapper.
	 */
	private function mapper(): object {
		return new class {
			public int $writes = 0;

			/**
			 * @param object $schema The schema.
			 */
			public function update(object $schema): object {
				$this->writes++;
				return $schema;
			}
		};
	}//end mapper()

	/**
	 * The services, optionally with a baseline store double.
	 *
	 * @param object|null $baselines The baseline store.
	 *
	 * @return array{container: ContainerInterface, logger: LoggerInterface}
	 */
	private function services(?object $baselines=null): array {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($baselines !== null);
		$container->method('get')->willReturnCallback(static fn (): ?object => $baselines);
		return ['container' => $container, 'logger' => $this->createMock(LoggerInterface::class)];
	}//end services()

	/**
	 * A team-only case type puts the scale on the schema, beside the configuration that was there, once.
	 *
	 * @return void
	 */
	public function testATeamOnlyCaseTypeWritesTheScaleBesideTheOtherKeys(): void {
		$schema = $this->schema(['objectNameField' => 'title', 'x-openregister-archive' => ['x' => 1]]);
		$mapper = $this->mapper();
		$teamOnly = new CaseTeamOnlyClassification();

		$this->assertTrue(condition: $teamOnly->apply(schemaMapper: $mapper, schema: $schema, caseTypes: self::TEAM_ONLY, services: $this->services()));
		$this->assertSame(expected: 'title', actual: $schema->configuration['objectNameField']);
		$this->assertSame(expected: ['x' => 1], actual: $schema->configuration['x-openregister-archive']);
		$this->assertSame(expected: 'groups', actual: $schema->configuration[CaseTeamOnlyScale::ANNOTATION]['administratorClearance']);

		// The same case types again: nothing to write.
		$this->assertFalse(condition: $teamOnly->apply(schemaMapper: $mapper, schema: $schema, caseTypes: self::TEAM_ONLY, services: $this->services()));
		$this->assertSame(expected: 1, actual: $mapper->writes);
	}//end testATeamOnlyCaseTypeWritesTheScaleBesideTheOtherKeys()

	/**
	 * When the last case type stops being team-only, the scale comes off and nothing else does.
	 *
	 * @return void
	 */
	public function testTheScaleComesOffWhenNoCaseTypeIsTeamOnly(): void {
		$schema = $this->schema(['objectNameField' => 'title']);
		$mapper = $this->mapper();
		$teamOnly = new CaseTeamOnlyClassification();
		$teamOnly->apply(schemaMapper: $mapper, schema: $schema, caseTypes: self::TEAM_ONLY, services: $this->services());

		$this->assertTrue(condition: $teamOnly->apply(schemaMapper: $mapper, schema: $schema, caseTypes: self::SHARED, services: $this->services()));
		$this->assertSame(expected: ['objectNameField' => 'title'], actual: $schema->configuration);
	}//end testTheScaleComesOffWhenNoCaseTypeIsTeamOnly()

	/**
	 * An instance without a team-only case type is never written.
	 *
	 * @return void
	 */
	public function testAnInstanceWithoutATeamOnlyCaseTypeIsLeftAlone(): void {
		$schema = $this->schema(null);
		$mapper = $this->mapper();

		$this->assertFalse(condition: (new CaseTeamOnlyClassification())->apply(schemaMapper: $mapper, schema: $schema, caseTypes: self::SHARED, services: $this->services()));
		$this->assertSame(expected: 0, actual: $mapper->writes);
		$this->assertNull(actual: $schema->configuration);
	}//end testAnInstanceWithoutATeamOnlyCaseTypeIsLeftAlone()

	/**
	 * A schema object without a configuration is not touched.
	 *
	 * @return void
	 */
	public function testASchemaWithoutConfigurationIsNotTouched(): void {
		$mapper = $this->mapper();

		$this->assertFalse(condition: (new CaseTeamOnlyClassification())->apply(schemaMapper: $mapper, schema: new \stdClass(), caseTypes: self::TEAM_ONLY, services: $this->services()));
		$this->assertSame(expected: 0, actual: $mapper->writes);
	}//end testASchemaWithoutConfigurationIsNotTouched()

	/**
	 * The scale is recorded in the existing shipped baseline, nested, so an upgrade does not read it as a local change.
	 *
	 * @return void
	 */
	public function testTheShippedBaselineRecordsTheScale(): void {
		if (class_exists('OCA\\OpenRegister\\Service\\ShippedBaseline\\ShippedDefinition') === false) {
			$this->markTestSkipped('OpenRegister is not on the autoload path');
		}

		$baselines = new class {
			/**
			 * @var array<string, mixed>|null
			 */
			public ?array $recorded = null;

			public function schemaSubject(string $slug): string {
				return 'schema:' . $slug;
			}

			/**
			 * @return array<string, mixed>
			 */
			public function read(string $subject): array {
				return [
					'definition' => ['authorization' => ['read' => ['x']], 'configuration' => ['x-openregister-archive' => ['x' => 1]]],
					'app' => 'dossiq',
					'appVersion' => '0.4.80',
				];
			}

			public function record(string $subject, object $shipped): bool {
				$this->recorded = $shipped->definition;
				return true;
			}
		};

		(new CaseTeamOnlyClassification())->apply(
			schemaMapper: $this->mapper(),
			schema: $this->schema([]),
			caseTypes: self::TEAM_ONLY,
			services: $this->services(baselines: $baselines)
		);

		$this->assertSame(expected: ['read' => ['x']], actual: $baselines->recorded['authorization']);
		$this->assertSame(expected: ['x' => 1], actual: $baselines->recorded['configuration']['x-openregister-archive']);
		$this->assertSame(expected: 'caseType', actual: $baselines->recorded['configuration'][CaseTeamOnlyScale::ANNOTATION]['property']);
	}//end testTheShippedBaselineRecordsTheScale()
}//end class
