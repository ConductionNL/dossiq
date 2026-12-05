<?php

/**
 * Records one projected annotation in a schema's shipped baseline.
 *
 * OpenRegister guards a schema's `x-openregister-*` annotations against an
 * upgrade: a value that differs from what the app shipped reads as an
 * administrator's local change and is kept, and a later shipped change to it is
 * held back as a conflict. An annotation dossiq projects at runtime (a value the
 * register JSON cannot hold, such as a tenant's clearances) would read that way.
 * Recording the projected value in the baseline makes it read as shipped.
 *
 * Only an existing baseline is aligned, and only the one annotation is touched.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Settings;

use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use Psr\Container\ContainerInterface;

/**
 * Aligns one annotation of a schema's shipped baseline with what dossiq projected.
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */
class ShippedAnnotationBaseline {

	/**
	 * OpenRegister's record of what an app shipped for a schema.
	 */
	private const BASELINE_STORE = 'OCA\\OpenRegister\\Service\\ShippedBaseline\\ShippedBaselineStore';

	/**
	 * A configuration with the annotation set, or removed when there is none.
	 *
	 * @param array<string, mixed>      $configuration The configuration.
	 * @param string                    $annotation    The annotation key.
	 * @param array<string, mixed>|null $block         The annotation's value, null to remove it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function withAnnotation(array $configuration, string $annotation, ?array $block): array {
		if ($block === null) {
			unset($configuration[$annotation]);
			return $configuration;
		}

		$configuration[$annotation] = $block;
		return $configuration;
	}//end withAnnotation()

	/**
	 * Record the annotation in the schema's existing shipped baseline.
	 *
	 * Lets a failing store throw: the caller decides how a failure is logged.
	 *
	 * @param ContainerInterface                                                $container The container OpenRegister's store is in.
	 * @param array{slug: string, annotation: string, block: array<string, mixed>|null} $target    The schema slug, the annotation key and its value.
	 *
	 * @return bool True when the baseline was rewritten.
	 *
	 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function align(ContainerInterface $container, array $target): bool {
		if ($container->has(self::BASELINE_STORE) === false) {
			return false;
		}

		['slug' => $slug, 'annotation' => $annotation, 'block' => $block] = $target;
		$baselines = $container->get(self::BASELINE_STORE);
		$subject   = $baselines->schemaSubject(slug: $slug);
		$baseline  = $baselines->read(subject: $subject);
		if (is_array($baseline['definition'] ?? null) === false) {
			return false;
		}

		$definition = $baseline['definition'];
		$stored     = ($definition['configuration'] ?? []);
		if (is_array($stored) === false) {
			$stored = [];
		}

		$aligned = $this->withAnnotation(configuration: $stored, annotation: $annotation, block: $block);
		if ($aligned === $stored && array_key_exists($annotation, $definition) === false) {
			return false;
		}

		// The nested form wins over a top-level annotation on read, so a
		// top-level copy is dropped rather than left to disagree.
		unset($definition[$annotation]);
		$definition['configuration'] = $aligned;
		$baselines->record(
			subject: $subject,
			shipped: new ShippedDefinition(definition: $definition, app: $baseline['app'], appVersion: $baseline['appVersion']),
		);
		return true;
	}//end align()
}//end class
