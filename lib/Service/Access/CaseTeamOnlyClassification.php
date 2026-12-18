<?php
/**
 * Writes the team-only classification scale onto the case schema.
 *
 * The scale itself is {@see CaseTeamOnlyScale}; this class puts it on the live
 * case schema's `configuration`, or takes it off when no case type is
 * team-only any more. {@see CaseTeamAccessProjector} calls it on every
 * projection, so a case type save and every register import keep it in step,
 * exactly as they keep the team rules.
 *
 * 🔴 ONLY THIS ONE KEY IS TOUCHED. Every other configuration key, the ones the
 * register JSON ships and the ones OpenRegister maintains itself, is left as it
 * is.
 *
 * 🔴 THE SHIPPED BASELINE IS ALIGNED. OpenRegister guards a schema's
 * `x-openregister-*` annotations against an upgrade: a value that differs from
 * what the app shipped reads as an administrator's local change and is kept.
 * The projected scale is not in the register JSON, so without this a later
 * shipped change to the case schema's annotations would be held back as a
 * conflict. Recording the scale in the baseline makes it read as shipped.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

use OCA\Dossiq\Service\Settings\ShippedAnnotationBaseline;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts the team-only scale on the case schema, or takes it off.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */
class CaseTeamOnlyClassification {

	/**
	 * Constructor.
	 *
	 * @param CaseTeamOnlyScale         $scale     Builds the block.
	 * @param ShippedAnnotationBaseline $baseline  Records the block in the shipped baseline.
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function __construct(
		private readonly CaseTeamOnlyScale $scale=new CaseTeamOnlyScale(),
		private readonly ShippedAnnotationBaseline $baseline=new ShippedAnnotationBaseline(),
	) {
	}//end __construct()

	/**
	 * Write the scale the case types ask for onto the schema when it differs.
	 *
	 * A schema object without a configuration (an older OpenRegister) is left
	 * alone and answers false.
	 *
	 * @param object                                                                    $schemaMapper OpenRegister's schema mapper.
	 * @param object                                                                    $schema       The case schema.
	 * @param array<int, array{id: string, teams: array<int, string>, teamOnly?: bool}> $caseTypes    Every case type.
	 * @param array{container: ContainerInterface, logger: LoggerInterface}             $services     The container and the logger.
	 *
	 * @return bool True when the schema was written.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
	 */
	public function apply(object $schemaMapper, object $schema, array $caseTypes, array $services): bool {
		if (method_exists($schema, 'getConfiguration') === false || method_exists($schema, 'setConfiguration') === false) {
			return false;
		}

		$desired       = $this->scale->block(caseTypes: $caseTypes);
		$configuration = $this->withScale(configuration: ($schema->getConfiguration() ?? []), block: $desired);
		$changed       = ($configuration !== ($schema->getConfiguration() ?? []));
		if ($changed === true) {
			$schema->setConfiguration($configuration);
			$schemaMapper->update($schema);
			$services['logger']->info(
				'Dossiq: wrote the team-only classification onto the case schema',
				['enabled' => ($desired !== null)]
			);
		}

		$this->alignBaseline(container: $services['container'], logger: $services['logger'], block: $desired);
		return $changed;
	}//end apply()

	/**
	 * Whether the schema carries the scale.
	 *
	 * A schema object without a configuration (an older OpenRegister) carries none.
	 *
	 * @param object $schema The case schema.
	 *
	 * @return bool True when the scale is on the schema.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
	 */
	public function isOn(object $schema): bool {
		if (method_exists($schema, 'getConfiguration') === false) {
			return false;
		}

		$configuration = ($schema->getConfiguration() ?? []);
		return (is_array($configuration) === true && isset($configuration[CaseTeamOnlyScale::ANNOTATION]) === true);
	}//end isOn()

	/**
	 * The configuration with the scale set, or removed when there is none.
	 *
	 * @param array<string, mixed>      $configuration The stored configuration.
	 * @param array<string, mixed>|null $block         The scale.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	public function withScale(array $configuration, ?array $block): array {
		return $this->baseline->withAnnotation(configuration: $configuration, annotation: CaseTeamOnlyScale::ANNOTATION, block: $block);
	}//end withScale()

	/**
	 * Record the scale in the case schema's shipped baseline, so it does not read as a local change.
	 *
	 * Only an existing baseline is aligned; a failure is logged and does not
	 * undo the schema write.
	 *
	 * @param ContainerInterface        $container The container.
	 * @param LoggerInterface           $logger    The logger.
	 * @param array<string, mixed>|null $block     The scale.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
	 */
	private function alignBaseline(ContainerInterface $container, LoggerInterface $logger, ?array $block): void {
		try {
			$this->baseline->align(
				container: $container,
				target: ['slug' => CaseTeamAccessProjector::CASE_SCHEMA_SLUG, 'annotation' => CaseTeamOnlyScale::ANNOTATION, 'block' => $block],
			);
		} catch (Throwable $e) {
			$logger->warning(
				'Dossiq: the case schema\'s shipped baseline was not aligned with the team-only classification',
				['exception' => $e->getMessage()]
			);
		}
	}//end alignBaseline()
}//end class
