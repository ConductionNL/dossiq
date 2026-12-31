<?php

/**
 * The published forms of any app that open a case of one case type, judged against that type.
 *
 * A form lives in the app that owns it (portaliq, dossiq's own Forms binding).
 * OpenRegister asks every app for the forms that write into a schema; this
 * keeps the ones whose fixed case type is the one being saved and judges each
 * against the case schema and the type's intake requirements.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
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
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\BoundFormsCheckInterface;
use OCA\Dossiq\Service\SettingsService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Judge the forms bound to a case type, and apply the outcome.
 *
 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
 */
class BoundFormsCheck implements BoundFormsCheckInterface {

	/**
	 * The event OpenRegister asks the owning apps for their forms with.
	 *
	 * @var string
	 */
	public const DEPENDENTS_EVENT = 'OCA\\OpenRegister\\Event\\FormDestinationDependentsEvent';

	/**
	 * OpenRegister's service that unpublishes a broken form and tells its author.
	 *
	 * @var string
	 */
	public const DEPENDENTS_CHECK = 'OCA\\OpenRegister\\Service\\Form\\FormDependentsCheck';

	/**
	 * The owning app's setting: `unpublish` (default) or `refuse`. OpenRegister's own key.
	 *
	 * @var string
	 */
	public const BREAK_SETTING = 'formDestinationBreak';

	/**
	 * Constructor.
	 *
	 * @param SettingsService        $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param IEventDispatcher       $dispatcher      Asks the owning apps for their forms.
	 * @param IAppConfig             $appConfig       Reads each owning app's break setting.
	 * @param IntakeFormBindingCheck $check           Judges one mapping against the case schema and the intake requirements.
	 * @param LoggerInterface        $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IEventDispatcher $dispatcher,
		private readonly IAppConfig $appConfig,
		private readonly IntakeFormBindingCheck $check,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a stored object is a case type.
	 *
	 * @param array<string, mixed> $object The object payload, `@self` included.
	 *
	 * @return bool True when it belongs to the case type schema.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function isCaseType(array $object): bool {
		$expected = $this->settingsService->getConfigValue('case_type_schema');
		$self = ($object['@self'] ?? []);
		$candidate = '';
		if (is_array($self) === true) {
			$candidate = (string)($self['schema'] ?? '');
		}

		if ($candidate === '') {
			$candidate = (string)($object['schema'] ?? '');
		}

		return ($expected !== '' && $candidate !== '' && ($candidate === $expected || str_ends_with($candidate, '/' . $expected) === true));
	}//end isCaseType()

	/**
	 * Judge every published form of another app that opens a case of this type.
	 *
	 * A draft case type is still being put together and is not judged. The
	 * case type's own Forms binding is part of the case type and is refused by
	 * the binding check itself, so it is left out here.
	 *
	 * @param array<string, mixed> $caseType The case type as it is being saved.
	 *
	 * @return array<string, mixed> OpenRegister's assessment shape: `refused`, `schema` and `affected` (id, app, title, break, findings, form).
	 *
	 * @psalm-return array{refused: bool, schema: string, affected: list<array<string, mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function assess(array $caseType): array {
		$assessment = ['refused' => false, 'schema' => '', 'affected' => []];
		if (($caseType['isDraft'] ?? false) === true) {
			return $assessment;
		}

		$schema = $this->check->caseSchema();
		if ($schema === null || class_exists(self::DEPENDENTS_EVENT) === false) {
			// An OpenRegister without the form destination check has no forms to ask for.
			return $assessment;
		}

		return $this->assessmentFor(schema: $schema, caseType: $caseType);
	}//end assess()

	/**
	 * Ask OpenRegister for the forms bound to the case schema and judge each one.
	 *
	 * @param object               $schema   The case schema.
	 * @param array<string, mixed> $caseType The case type as it is being saved.
	 *
	 * @return array{refused: bool, schema: string, affected: list<array<string, mixed>>} The assessment.
	 */
	private function assessmentFor(object $schema, array $caseType): array {
		$assessment = ['refused' => false, 'schema' => '', 'affected' => []];
		if (is_callable([$schema, 'getSlug']) === true) {
			$assessment['schema'] = (string)$schema->getSlug();
		}

		return array_merge($assessment, $this->judgedForms(forms: $this->dependentsOf(schema: $schema), caseType: $caseType));
	}//end assessmentFor()

	/**
	 * The published forms of every app that submit into the case schema, as their owners announce them.
	 *
	 * @param object $schema The case schema.
	 *
	 * @return iterable<object> OpenRegister's `FormDependent`s.
	 */
	private function dependentsOf(object $schema): iterable {
		$eventClass = self::DEPENDENTS_EVENT;
		$event = new $eventClass(schema: $schema);
		$this->dispatcher->dispatchTyped($event);

		return $event->getForms();
	}//end dependentsOf()

	/**
	 * Every form of another app that opens a case of this type, judged or not.
	 *
	 * The case type page lists them all, the ones whose mapping fits as well as
	 * the broken ones, so an administrator sees what a change would touch before
	 * publishing it. A draft case type is listed too: the forms are bound to
	 * the type, not to its version.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array<int, array{id: string, app: string, title: string, mappedFields: int, findings: array<int, array<string, mixed>>}>
	 *         The forms, without the form objects.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function boundForms(array $caseType): array {
		$schema = $this->check->caseSchema();
		if ($schema === null || class_exists(self::DEPENDENTS_EVENT) === false) {
			return [];
		}

		$names = $this->namesOf(caseType: $caseType);
		$rows  = [];
		foreach ($this->dependentsOf(schema: $schema) as $form) {
			if ($this->isBoundElsewhere(form: $form, names: $names) === true) {
				$rows[] = $this->boundFormRow(form: $form, caseType: $caseType);
			}
		}

		return $rows;
	}//end boundForms()

	/**
	 * One bound form as the case type page lists it, without the form object.
	 *
	 * @param object               $form     OpenRegister's `FormDependent`.
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array{id: string, app: string, title: string, mappedFields: int, findings: array<int, array<string, mixed>>}
	 */
	private function boundFormRow(object $form, array $caseType): array {
		return [
			'id'           => (string) $form->id,
			'app'          => (string) $form->app,
			'title'        => (string) $form->title,
			'mappedFields' => count(array_filter((array) ($form->mapping['fields'] ?? []), 'is_array')),
			'findings'     => $this->check->findingsOfMapping(caseType: $caseType, mapping: $form->mapping, audience: $form->audience),
		];
	}//end boundFormRow()

	/**
	 * Every judged form, and whether any of them refuses the save.
	 *
	 * @param iterable<object>     $forms    OpenRegister's `FormDependent`s.
	 * @param array<string, mixed> $caseType The case type as it is being saved.
	 *
	 * @return array{refused: bool, affected: list<array<string, mixed>>} The refusal and the judged forms.
	 */
	private function judgedForms(iterable $forms, array $caseType): array {
		$judged = ['refused' => false, 'affected' => []];
		$names = $this->namesOf(caseType: $caseType);
		foreach ($forms as $form) {
			if ($this->isBoundElsewhere(form: $form, names: $names) === false) {
				continue;
			}

			$entry = $this->judged(form: $form, caseType: $caseType);
			if ($entry === null) {
				continue;
			}

			$judged['refused'] = ($judged['refused'] || $entry['break'] === 'refuse');
			$judged['affected'][] = $entry;
		}

		return $judged;
	}//end judgedForms()

	/**
	 * Whether an announced form is another app's form that opens a case of this type.
	 *
	 * @param object             $form  OpenRegister's `FormDependent`.
	 * @param array<int, string> $names The names the case type answers to.
	 *
	 * @return bool TRUE when the form is another app's and its fixed case type is one of the names.
	 */
	private function isBoundElsewhere(object $form, array $names): bool {
		$fixed = ($form->mapping['fixed'] ?? null);
		if ($form->app === AppIdentity::APP_ID || is_array($fixed) === false) {
			return false;
		}

		return in_array(trim((string)($fixed['caseType'] ?? '')), $names, true);
	}//end isBoundElsewhere()

	/**
	 * One bound form, judged, or null when it has no findings.
	 *
	 * @param object               $form     OpenRegister's `FormDependent`.
	 * @param array<string, mixed> $caseType The case type as it is being saved.
	 *
	 * @return array<string, mixed>|null id, app, title, break, findings and form.
	 */
	private function judged(object $form, array $caseType): ?array {
		$findings = $this->check->findingsOfMapping(caseType: $caseType, mapping: $form->mapping, audience: $form->audience);
		if ($findings === []) {
			return null;
		}

		$break = 'unpublish';
		if ($this->appConfig->getValueString($form->app, self::BREAK_SETTING, 'unpublish') === 'refuse') {
			$break = 'refuse';
		}

		return ['id' => $form->id, 'app' => $form->app, 'title' => $form->title, 'break' => $break, 'findings' => $findings, 'form' => $form];
	}//end judged()

	/**
	 * After the case type is stored: unpublish each broken form and tell its author.
	 *
	 * OpenRegister does both, through the closure the owning app gave. An
	 * OpenRegister without that service leaves the forms as they are, and
	 * that is logged as an error: the forms then open no case.
	 *
	 * @param array<string, mixed> $assessment What `assess()` answered.
	 *
	 * @return array<int, array<string, mixed>> Each affected form with its outcome (id, app, title, outcome, findings).
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function apply(array $assessment): array {
		if (($assessment['affected'] ?? []) === []) {
			return [];
		}

		$dependents = $this->settingsService->getOpenRegisterClass(self::DEPENDENTS_CHECK);
		if ($dependents === null || method_exists($dependents, 'apply') === false) {
			$this->logCannotUnpublish(affected: $assessment['affected']);
			return [];
		}

		$outcomes = $dependents->apply(assessment: $assessment);
		if (is_array($outcomes) === false) {
			return [];
		}

		return array_values($outcomes);
	}//end apply()

	/**
	 * Log that broken forms stay published because OpenRegister cannot unpublish them.
	 *
	 * @param array<int, array<string, mixed>> $affected The affected forms.
	 *
	 * @return void
	 */
	private function logCannotUnpublish(array $affected): void {
		$this->logger->error(
			'Dossiq intake: published forms no longer fit their case type and OpenRegister cannot unpublish them',
			['forms' => array_column($affected, 'id')]
		);
	}//end logCannotUnpublish()

	/**
	 * The sentence a refused case type save answers with.
	 *
	 * @param array<string, mixed> $assessment What `assess()` answered.
	 *
	 * @return string The sentence, naming each form and what it lacks.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function sentenceFor(array $assessment): string {
		$parts = [];
		foreach (($assessment['affected'] ?? []) as $entry) {
			$messages = array_map(
				static fn (array $finding): string => trim(
					(string)($finding['message'] ?? ((string)($finding['property'] ?? '') . ': ' . (string)($finding['code'] ?? '')))
				),
				array_filter((array)($entry['findings'] ?? []), 'is_array')
			);
			$parts[] = sprintf('"%s" (%s): %s', (string)($entry['title'] ?? ''), (string)($entry['app'] ?? ''), implode(' ', $messages));
		}

		return 'A published form would no longer open a case of this type. ' . implode(' ', $parts);
	}//end sentenceFor()

	/**
	 * The affected forms without the form objects, for a response or a log line.
	 *
	 * @param array<string, mixed> $assessment What `assess()` answered.
	 *
	 * @return array<int, array<string, mixed>> id, app, title, break and findings per form.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function listed(array $assessment): array {
		return array_map(
			static fn (array $entry): array => array_diff_key($entry, ['form' => true]),
			array_values((array)($assessment['affected'] ?? []))
		);
	}//end listed()

	/**
	 * The names a form may use for this case type: its id, uuid and slug.
	 *
	 * @param array<string, mixed> $caseType The case type.
	 *
	 * @return array<int, string> The names, without empty ones.
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-publishing-a-case-type-must-re-check-the-forms-bound-to-it
	 */
	#[Override]
	public function namesOf(array $caseType): array {
		$self = ($caseType['@self'] ?? []);
		$candidates = [($caseType['id'] ?? ''), ($caseType['uuid'] ?? ''), ($caseType['slug'] ?? '')];
		if (is_array($self) === true) {
			$candidates[] = ($self['id'] ?? '');
			$candidates[] = ($self['uuid'] ?? '');
			$candidates[] = ($self['slug'] ?? '');
		}

		$names = [];
		foreach ($candidates as $candidate) {
			if (is_scalar($candidate) === true && trim((string)$candidate) !== '') {
				$names[] = trim((string)$candidate);
			}
		}

		return array_values(array_unique($names));
	}//end namesOf()
}//end class
