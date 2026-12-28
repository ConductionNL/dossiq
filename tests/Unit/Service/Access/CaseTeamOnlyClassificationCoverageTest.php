<?php

/**
 * CaseTeamOnlyClassification baseline-failure test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Access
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
 * @spec openspec/specs/document-clearance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Access;

use OCA\Dossiq\Service\Access\CaseTeamOnlyClassification;
use OCA\Dossiq\Service\Access\CaseTeamOnlyScale;
use OCA\Dossiq\Service\Settings\ShippedAnnotationBaseline;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Access\CaseTeamOnlyClassification::class)]
#[UsesClass(\OCA\Dossiq\Service\Access\CaseTeamOnlyScale::class)]
class CaseTeamOnlyClassificationCoverageTest extends TestCase {

	/**
	 * A failing baseline alignment is logged and the schema write stands.
	 *
	 * @return void
	 */
	public function testAFailingBaselineIsLoggedAndTheWriteStands(): void {
		$schema = new class {
			/**
			 * The stored configuration.
			 *
			 * @var array<string, mixed>|null
			 */
			public ?array $configuration = ['other' => 1];

			/**
			 * The configuration.
			 *
			 * @return array<string, mixed>|null
			 */
			public function getConfiguration(): ?array {
				return $this->configuration;
			}//end getConfiguration()

			/**
			 * Sets the configuration.
			 *
			 * @param array<string, mixed>|null $configuration The configuration.
			 *
			 * @return void
			 */
			public function setConfiguration(?array $configuration): void {
				$this->configuration = $configuration;
			}//end setConfiguration()
		};
		$mapper = new class {
			/**
			 * Writes.
			 *
			 * @var integer
			 */
			public int $writes = 0;

			/**
			 * Records the write.
			 *
			 * @param object $schema The schema.
			 *
			 * @return object The schema.
			 */
			public function update(object $schema): object {
				$this->writes++;
				return $schema;
			}//end update()
		};
		$baseline = $this->createMock(originalClassName: ShippedAnnotationBaseline::class);
		$baseline->method('withAnnotation')->willReturn(['other' => 1, 'scale' => ['x']]);
		$baseline->expects($this->once())->method('align')->willThrowException(new RuntimeException('baseline locked'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq: the case schema\'s shipped baseline was not aligned with the team-only classification',
			['exception' => 'baseline locked']
		);

		$changed = (new CaseTeamOnlyClassification(scale: new CaseTeamOnlyScale(), baseline: $baseline))->apply(
			schemaMapper: $mapper,
			schema: $schema,
			caseTypes: [['id' => 'ct-wmo', 'teams' => ['wijkteam-noord'], 'teamOnly' => true]],
			services: ['container' => $this->createMock(originalClassName: ContainerInterface::class), 'logger' => $logger]
		);

		$this->assertTrue(condition: $changed);
		$this->assertSame(expected: 1, actual: $mapper->writes);
		$this->assertSame(expected: ['other' => 1, 'scale' => ['x']], actual: $schema->configuration);
	}//end testAFailingBaselineIsLoggedAndTheWriteStands()

	/**
	 * The scale is on only when the schema's configuration carries the classification annotation.
	 *
	 * @return void
	 */
	public function testTheScaleIsOnOnlyWithTheAnnotationInTheConfiguration(): void {
		$classification = new CaseTeamOnlyClassification();
		$schemaWith = static function (?array $configuration): object {
			return new class($configuration) {
				/**
				 * Constructor.
				 *
				 * @param array<string, mixed>|null $configuration The configuration.
				 */
				public function __construct(private readonly ?array $configuration) {
				}//end __construct()

				/**
				 * The configuration.
				 *
				 * @return array<string, mixed>|null
				 */
				public function getConfiguration(): ?array {
					return $this->configuration;
				}//end getConfiguration()
			};
		};

		$this->assertTrue(condition: $classification->isOn(schema: $schemaWith([CaseTeamOnlyScale::ANNOTATION => ['scale' => []]])));
		$this->assertFalse(condition: $classification->isOn(schema: $schemaWith(['other' => 1])));
		$this->assertFalse(condition: $classification->isOn(schema: $schemaWith(null)));
		// An older OpenRegister schema without a configuration carries no scale.
		$this->assertFalse(condition: $classification->isOn(schema: new class {
		}));
	}//end testTheScaleIsOnOnlyWithTheAnnotationInTheConfiguration()
}//end class
