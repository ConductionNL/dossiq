<?php

/**
 * One projected annotation is recorded in a schema's shipped baseline, and nothing else changes.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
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
 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ShippedAnnotationBaseline;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for {@see ShippedAnnotationBaseline}.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Settings\ShippedAnnotationBaseline::class)]
class ShippedAnnotationBaselineTest extends TestCase {

	/**
	 * A baseline store double holding one definition.
	 *
	 * @param array<string, mixed>|null $definition The stored definition, null for no baseline.
	 *
	 * @return object The store.
	 */
	private function store(?array $definition): object {
		return new class ($definition) {
			/**
			 * @var array<string, mixed>|null
			 */
			public ?array $recorded = null;

			/**
			 * @param array<string, mixed>|null $definition The stored definition.
			 */
			public function __construct(private ?array $definition) {
			}

			/**
			 * @param string $slug The schema slug.
			 *
			 * @return string
			 */
			public function schemaSubject(string $slug): string {
				return 'schema:' . $slug;
			}

			/**
			 * @param string $subject The baseline subject.
			 *
			 * @return array<string, mixed>|null
			 */
			public function read(string $subject): ?array {
				if ($this->definition === null) {
					return null;
				}

				return ['definition' => $this->definition, 'app' => 'dossiq', 'appVersion' => '0.4.89'];
			}

			/**
			 * @param string $subject The baseline subject.
			 * @param object $shipped The shipped definition.
			 *
			 * @return bool
			 */
			public function record(string $subject, object $shipped): bool {
				$this->recorded = $shipped->definition;
				return true;
			}
		};
	}//end store()

	/**
	 * A container holding the store, or not.
	 *
	 * @param object|null $store The store.
	 *
	 * @return ContainerInterface
	 */
	private function container(?object $store): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn($store !== null);
		$container->method('get')->willReturn($store);
		return $container;
	}//end container()

	/**
	 * Setting and removing the annotation leaves every other key alone.
	 *
	 * @return void
	 */
	public function testWithAnnotationSetsAndRemovesOneKey(): void {
		$baseline = new ShippedAnnotationBaseline();

		$this->assertSame(
			expected: ['a' => 1, 'x' => ['b' => 2]],
			actual: $baseline->withAnnotation(configuration: ['a' => 1], annotation: 'x', block: ['b' => 2])
		);
		$this->assertSame(
			expected: ['a' => 1],
			actual: $baseline->withAnnotation(configuration: ['a' => 1, 'x' => ['b' => 2]], annotation: 'x', block: null)
		);
	}//end testWithAnnotationSetsAndRemovesOneKey()

	/**
	 * Without the store, or without a baseline, nothing is recorded.
	 *
	 * @return void
	 */
	public function testNothingIsRecordedWithoutAStoreOrABaseline(): void {
		$baseline = new ShippedAnnotationBaseline();
		$target   = ['slug' => 's', 'annotation' => 'x', 'block' => ['b' => 2]];

		$this->assertFalse(condition: $baseline->align(container: $this->container(store: null), target: $target));
		$store = $this->store(definition: null);
		$this->assertFalse(condition: $baseline->align(container: $this->container(store: $store), target: $target));
		$this->assertNull(actual: $store->recorded);
	}//end testNothingIsRecordedWithoutAStoreOrABaseline()

	/**
	 * The annotation is recorded nested, a top-level copy dropped, and an aligned baseline left alone.
	 *
	 * @return void
	 */
	public function testTheAnnotationIsRecordedNestedOnce(): void {
		$baseline = new ShippedAnnotationBaseline();
		$store    = $this->store(definition: ['x' => ['old' => true], 'properties' => ['p' => []], 'configuration' => ['a' => 1]]);
		$target   = ['slug' => 's', 'annotation' => 'x', 'block' => ['b' => 2]];

		$this->assertTrue(condition: $baseline->align(container: $this->container(store: $store), target: $target));
		$this->assertSame(
			expected: ['properties' => ['p' => []], 'configuration' => ['a' => 1, 'x' => ['b' => 2]]],
			actual: $store->recorded
		);

		$aligned = $this->store(definition: ['configuration' => ['x' => ['b' => 2]]]);
		$this->assertFalse(condition: $baseline->align(container: $this->container(store: $aligned), target: $target));
		$this->assertNull(actual: $aligned->recorded);
	}//end testTheAnnotationIsRecordedNestedOnce()

	/**
	 * A baseline whose configuration is not a map is rewritten with the
	 * annotation as its only configuration key, not refused.
	 *
	 * @return void
	 */
	public function testAConfigurationThatIsNotAMapStartsEmpty(): void {
		$baseline = new ShippedAnnotationBaseline();
		$store    = $this->store(definition: ['properties' => ['p' => []], 'configuration' => 'broken']);
		$target   = ['slug' => 's', 'annotation' => 'x', 'block' => ['b' => 2]];

		$this->assertTrue(condition: $baseline->align(container: $this->container(store: $store), target: $target));
		$this->assertSame(
			expected: ['properties' => ['p' => []], 'configuration' => ['x' => ['b' => 2]]],
			actual: $store->recorded
		);
	}//end testAConfigurationThatIsNotAMapStartsEmpty()
}//end class
