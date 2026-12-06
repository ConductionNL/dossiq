<?php

/**
 * Dossiq Case Type Publish Service.
 *
 * Publishing is the one thing on the case type page that needs an ORDER, which
 * is why it is code and everything else in this change is configuration
 * (ADR-031, design D5): validate FIRST, and only then clear the draft flag,
 * mark the active workflow template published and write the change note. A
 * declarative action cannot express "refuse if, otherwise these three writes".
 *
 * The validation is its own, not `ZgwZtcRulesService::validatePublish()`, for
 * one reason that matters: that method asks the store for `statusType where
 * caseType = X`, which is a CHILD type's own rows. A child that derives its
 * lifecycle from a parent has none, so it would be refused with "at least one
 * status type must be defined" while showing four statuses on its own page.
 * This reads through `CaseTypeResolver`, so what is validated is what the page
 * shows. The ZGW layer keeps its own answer on purpose: it mirrors the
 * catalogue as DECLARED, which is what a ZGW client asked for.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\CaseTypePublishServiceInterface;
use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\CaseType\CaseTypeRuleProjector;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow;
use OCA\Dossiq\Service\CaseType\PublicationChecks;
use OCA\Dossiq\Service\Status\CaseStateFieldRuleProjector;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Validates a draft case type and publishes it.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
class CaseTypePublishService implements CaseTypePublishServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param SettingsService         $settingsService  Bridge to OpenRegister + config.
	 * @param CaseTypeStore           $store            The app's one case type reader.
	 * @param PublicationChecks       $checks           What stands between this draft and being published.
	 * @param CaseStateFieldRuleProjector $fieldRules   What each status asks of the fields on the case.
	 * @param CaseFieldRoleProjector  $fieldRoles       What each role may see and change on the case.
	 * @param CaseTypeVersionWindow   $window           When a version starts and stops being offered.
	 * @param LoggerInterface         $logger           The logger.
	 * @param CaseTypeRuleProjector|null $rules         What the case type's conditional rules do, on the engines that own the actions.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeStore $store,
		private readonly PublicationChecks $checks,
		private readonly CaseStateFieldRuleProjector $fieldRules,
		private readonly CaseFieldRoleProjector $fieldRoles,
		private readonly CaseTypeVersionWindow $window,
		private readonly LoggerInterface $logger,
		private readonly ?CaseTypeRuleProjector $rules = null,
	) {
	}//end __construct()

	/**
	 * What publishing this case type should say out loud without refusing.
	 *
	 * 🔴 A WARNING AND NOT A FINDING, ON PURPOSE. A finding blocks publication,
	 * and a case type may genuinely owe no acknowledgement of receipt, so
	 * refusing would make a lawful configuration unpublishable. What must not
	 * happen is the duty coming OFF quietly: Awb 4:3a owes a confirmation to
	 * every electronic submission, and an app that stops sending one still
	 * reads green. So publication says so and names the article, and the person
	 * publishing decides.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, string> The warnings, empty when nothing is off.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 */
	#[Override]
	public function warnings(string $caseTypeId): array {
		return $this->checks->warnings(caseTypeId: $caseTypeId);
	}//end warnings()

	/**
	 * What stands between this draft and being published.
	 *
	 * Returns the findings as sentences a person can act on, never as codes:
	 * the list is rendered straight into the Publish dialog, and "no findings"
	 * is the empty array.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<int, string> The findings, empty when the draft is publishable.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	#[Override]
	public function validate(string $caseTypeId): array {
		return $this->checks->validate(caseTypeId: $caseTypeId);
	}//end validate()

	/**
	 * Publish a draft case type.
	 *
	 * Validation runs first and a non-empty finding list stops everything: a
	 * partial publish — draft flag cleared, workflow template still a draft —
	 * is worse than no publish, because nothing afterwards says which half ran.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 * @param string $changeNote  What changed in this version.
	 *
	 * @return array<string, mixed> `{published: bool, findings: string[], warnings: string[], version: ?int}`.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 * @spec openspec/specs/case-types/spec.md#requirement-rules-are-evaluated-by-the-engines-that-own-the-actions
	 */
	#[Override]
	public function publish(string $caseTypeId, string $changeNote): array {
		$findings = $this->validate(caseTypeId: $caseTypeId);
		$warnings = $this->warnings(caseTypeId: $caseTypeId);
		if ($findings !== []) {
			return $this->notPublished(findings: $findings, warnings: $warnings);
		}

		$today = $this->window->today();

		$caseType = $this->publishableCaseType(caseTypeId: $caseTypeId);

		if ($this->save(schemaKey: 'case_type_schema', object: $caseType) === false) {
			return $this->notPublished(findings: ['The case type could not be saved.'], warnings: $warnings);
		}

		$this->window->closePrevious(
			caseType: $caseType,
			caseTypeId: $caseTypeId,
			takesEffect: (string)($caseType['validFrom'] ?? $today)
		);

		$warnings = $this->publishProjections(caseTypeId: $caseTypeId, warnings: $warnings);

		$version = $this->publishActiveTemplate(caseTypeId: $caseTypeId, changeNote: $changeNote);

		return $this->published(caseTypeId: $caseTypeId, outcome: ['warnings' => $warnings, 'version' => $version]);
	}//end publish()

	/**
	 * The answer for a publish that did not happen.
	 *
	 * @param array<int, string> $findings Why it did not happen.
	 * @param array<int, string> $warnings The warnings found beside them.
	 *
	 * @return array<string, mixed> `{published: false, findings: string[], warnings: string[], version: null}`.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function notPublished(array $findings, array $warnings): array {
		return [
			'published' => false,
			'findings' => $findings,
			'warnings' => $warnings,
			'version' => null,
		];
	}//end notPublished()

	/**
	 * The stored case type, marked published, opened in its validity window,
	 * with its entry requirements derived.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 *
	 * @return array<string, mixed> The case type, ready to save.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function publishableCaseType(string $caseTypeId): array {
		$caseType = $this->store->readCaseType(caseTypeId: $caseTypeId);
		$caseType['isDraft'] = false;
		if ((int)($caseType['version'] ?? 0) < 1) {
			$caseType['version'] = 1;
		}

		$caseType = $this->window->open(caseType: $caseType);
		if ($this->rules !== null) {
			$caseType['entryRequirements'] = $this->rules->entryRequirements(caseType: $caseType);
		}

		return $caseType;
	}//end publishableCaseType()

	/**
	 * Write the field and role projections and the rules onto the case schema.
	 *
	 * @param string             $caseTypeId CaseType UUID.
	 * @param array<int, string> $warnings   The warnings so far.
	 *
	 * @return array<int, string> The warnings, with the rules' own added.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function publishProjections(string $caseTypeId, array $warnings): array {
		// What each status asks of the fields goes onto the case schema HERE,
		// at the one moment a case type stops being a draft. Any earlier and a
		// half-written status would start refusing saves on cases already
		// running; any later and there is no later, because publication is the
		// only write dossiq owns on a case type. It never fails the publish: a
		// projection that cannot be written is logged and the declarations wait
		// on the rows for the next publish.
		$this->fieldRules->publish(caseTypeId: $caseTypeId);

		// The role half goes onto the same schema at the same moment, and onto
		// the PROPERTIES rather than the lifecycle. It is a second write and not
		// a second decision: a case in a state this type does not declare has no
		// lifecycle rule to apply, and the property block is what keeps the field
		// from the role there. It never fails the publish either.
		$this->fieldRoles->publish(caseTypeId: $caseTypeId);

		if ($this->rules !== null) {
			$warnings = array_merge($warnings, $this->rules->publish(caseTypeId: $caseTypeId));
		}

		return $warnings;
	}//end publishProjections()

	/**
	 * The answer for a publish that happened, logged when it carries warnings.
	 *
	 * @param string                                             $caseTypeId CaseType UUID.
	 * @param array{warnings: array<int, string>, version: int|null} $outcome    The warnings, and the published template version.
	 *
	 * @return array<string, mixed> `{published: true, findings: [], warnings: string[], version: ?int}`.
	 *
	 * @spec openspec/specs/zaaktype-versioning/spec.md
	 */
	private function published(string $caseTypeId, array $outcome): array {
		['warnings' => $warnings, 'version' => $version] = $outcome;
		if ($warnings !== []) {
			$this->logger->warning(
				'Case type publish: published with warnings',
				['caseType' => $caseTypeId, 'warnings' => $warnings]
			);
		}

		return [
			'published' => true,
			'findings' => [],
			'warnings' => $warnings,
			'version' => $version,
		];
	}//end published()

	/**
	 * Mark the case type's active workflow template published, with the note.
	 *
	 * A case type with no workflow template publishes anyway and answers a null
	 * version. Refusing would block every case type that drives its lifecycle
	 * from transitions alone, and those are the majority.
	 *
	 * @param string $caseTypeId CaseType UUID.
	 * @param string $changeNote What changed in this version.
	 *
	 * @return integer|null The published template's version, or null when there is none.
	 */
	private function publishActiveTemplate(string $caseTypeId, string $changeNote): ?int {
		$template = $this->store->activeTemplate(caseTypeId: $caseTypeId);
		if ($template === []) {
			return null;
		}

		$template['isDraft'] = false;
		$template['lifecycleStatus'] = 'published';
		if (trim($changeNote) !== '') {
			$template['description'] = $changeNote;
		}

		if ($this->save(schemaKey: 'workflow_template_schema', object: $template) === false) {
			return null;
		}

		return (int)($template['version'] ?? 1);
	}//end publishActiveTemplate()

	/**
	 * Write one object back to its configured schema.
	 *
	 * @param string               $schemaKey The settings key naming the schema.
	 * @param array<string, mixed> $object    The object to save.
	 *
	 * @return boolean True when it was written.
	 */
	private function save(string $schemaKey, array $object): bool {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: $schemaKey);

		if ($objectService === null || $register === '' || $schema === '') {
			return false;
		}

		try {
			$objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Case type publish: save failed',
				['exception' => $e->getMessage(), 'schema' => $schemaKey]
			);
			return false;
		}

		return true;
	}//end save()
}//end class
