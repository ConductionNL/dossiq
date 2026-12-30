<?php

/**
 * What a resident can start from the portal, per case type that says so.
 *
 * A case type declares `portalStart` (label, summary, and what the form asks
 * for the title and the description) when a resident may start it from the
 * portal. Each becomes a create action that opens a case of that type, tagged
 * with the type's portal theme, so it shows under "Wat kan ik regelen" on the
 * overview and on the theme page. Which procedures a resident starts online is
 * configuration; this code names none of them.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;


/**
 * The start actions of the case types a resident may start.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PortalStarts {

	/**
	 * What the title field asks when the case type names nothing.
	 */
	private const TITLE_LABEL = 'Waar gaat het over?';

	/**
	 * What the description field asks when the case type names nothing.
	 */
	private const DESCRIPTION_LABEL = 'Vertel ons meer';

	/**
	 * What a case type's own form (`portalStart.form`) may carry over into its
	 * start action, as the Woo request's action declares them.
	 */
	private const FORM_KEYS = ['requiredFields', 'fieldConfigs', 'optionsProviders', 'fieldMap', 'steps', 'draft', 'confirmation'];

	/**
	 * One create action per startable case type.
	 *
	 * @param array<int, array<string, mixed>> $caseTypes The case type rows that declare `portalStart`.
	 * @param array<string, mixed>             $filing    What every resident filing that opens a case shares.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function actions(array $caseTypes, array $filing): array {
		$actions = [];
		foreach ($caseTypes as $caseType) {
			$action = $this->action(caseType: $caseType, filing: $filing);
			if ($action !== null) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end actions()

	/**
	 * The action id of a case type: `start` and its identifier in camel case.
	 *
	 * @param string $identifier The case type identifier.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public static function idOf(string $identifier): string {
		$words = (array)preg_split('/[^a-z0-9]+/', strtolower($identifier), -1, PREG_SPLIT_NO_EMPTY);

		return 'start'.implode('', array_map('ucfirst', $words));
	}//end idOf()

	/**
	 * The action of one case type, or null when it lacks an id, an identifier, a label or a summary.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 * @param array<string, mixed> $filing   What every resident filing shares.
	 *
	 * @return array<string, mixed>|null
	 */
	private function action(array $caseType, array $filing): ?array {
		$start = (array)($caseType['portalStart'] ?? []);
		$head  = $this->head(caseType: $caseType, start: $start);
		if ($head === null) {
			return null;
		}

		$head['titleLabel']       = $this->labelOr(value: $this->text(value: ($start['titleLabel'] ?? null)), fallback: self::TITLE_LABEL);
		$head['descriptionLabel'] = $this->labelOr(value: $this->text(value: ($start['descriptionLabel'] ?? null)), fallback: self::DESCRIPTION_LABEL);
		$action = $this->withOwnForm(action: $this->baseAction(head: $head, filing: $filing), start: $start);
		$theme  = (new CaseTypeTheme())->themeOf(caseType: $caseType);
		if ($theme !== null) {
			$action['theme'] = $theme;
		}

		return $action + $this->iconOf(start: $start);
	}//end action()

	/**
	 * The id, identifier, label and summary of a case type's start, or null when one is empty.
	 *
	 * @param array<string, mixed> $caseType The case type row.
	 * @param array<string, mixed> $start    The case type's portalStart.
	 *
	 * @return array<string, string>|null
	 */
	private function head(array $caseType, array $start): ?array {
		$head = [
			'id'         => trim((string)($caseType['id'] ?? ($caseType['@self']['id'] ?? ''))),
			'identifier' => trim((string)($caseType['identifier'] ?? '')),
			'label'      => $this->text(value: ($start['label'] ?? null)),
			'summary'    => $this->text(value: ($start['summary'] ?? null)),
		];
		if (in_array('', $head, true) === true) {
			return null;
		}

		return $head;
	}//end head()

	/**
	 * The default create action: title, description and attachments.
	 *
	 * @param array<string, string> $head   The id, identifier, label, summary and the two field labels.
	 * @param array<string, mixed>  $filing What every resident filing shares.
	 *
	 * @return array<string, mixed>
	 */
	private function baseAction(array $head, array $filing): array {
		return [
			'id' => self::idOf(identifier: $head['identifier']),
			'type' => 'create',
			'label' => $head['label'],
			'summary' => $head['summary'],
			...$filing,
			'fields' => ['title', 'description', 'attachments'],
			// Stamped server-side, like every filing's.
			'defaults' => ['caseType' => $head['id'], 'intakeChannel' => 'website'],
			'requiredFields' => ['title'],
			'fieldConfigs' => $this->baseFieldConfigs(head: $head),
			'successMessage' => 'Wij hebben uw aanvraag ontvangen. U vindt hem onder Mijn zaken.',
		];
	}//end baseAction()

	/**
	 * The words of the default form's three fields.
	 *
	 * @param array<string, string> $head The head with the two field labels.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function baseFieldConfigs(array $head): array {
		return [
			'title' => ['label' => $head['titleLabel']],
			'description' => ['label' => $head['descriptionLabel'], 'size' => 'large'],
			'attachments' => ['label' => 'Stukken die u meestuurt'],
		];
	}//end baseFieldConfigs()

	/**
	 * A label the case type names, or the fallback when it names nothing.
	 *
	 * @param string $value    The label the case type names, trimmed.
	 * @param string $fallback The label when it names nothing.
	 *
	 * @return string
	 */
	private function labelOr(string $value, string $fallback): string {
		if ($value === '') {
			return $fallback;
		}

		return $value;
	}//end labelOr()

	/**
	 * The action with the case type's own form, when `portalStart.form` declares
	 * one: its fields with their words, options, steps, field map and draft
	 * retention replace the title, description and attachments form, so a
	 * procedure asks its own questions as configuration (decision 182).
	 * `form.defaults` adds stamped values under the case type and channel,
	 * which always win. A form without fields is ignored.
	 *
	 * @param array<string, mixed> $action The default action.
	 * @param array<string, mixed> $start  The case type's portalStart.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-case-type-may-start-with-a-form-of-its-own-req-ppt-004
	 */
	private function withOwnForm(array $action, array $start): array {
		$form = $start['form'] ?? null;
		if (is_array($form) === false || $this->isFieldList(fields: ($form['fields'] ?? null)) === false) {
			return $action;
		}

		$action = $this->withFormParts(action: $action, form: $form);
		$action = $this->withFormTexts(action: $action, form: $form);
		if (is_array($form['defaults'] ?? null) === true) {
			$action['defaults'] = array_merge($form['defaults'], $action['defaults']);
		}

		return $action;
	}//end withOwnForm()

	/**
	 * The action with the form's fields and the parts it may carry over.
	 *
	 * @param array<string, mixed> $action The action.
	 * @param array<string, mixed> $form   The case type's `portalStart.form`.
	 *
	 * @return array<string, mixed>
	 */
	private function withFormParts(array $action, array $form): array {
		$action['fields']         = array_values($form['fields']);
		$action['requiredFields'] = [];
		$action['fieldConfigs']   = [];
		foreach (self::FORM_KEYS as $key) {
			if (is_array($form[$key] ?? null) === true) {
				$action[$key] = $form[$key];
			}
		}

		return $action;
	}//end withFormParts()

	/**
	 * The action with the form's own submit label and success message.
	 *
	 * @param array<string, mixed> $action The action.
	 * @param array<string, mixed> $form   The case type's `portalStart.form`.
	 *
	 * @return array<string, mixed>
	 */
	private function withFormTexts(array $action, array $form): array {
		foreach (['submitLabel', 'successMessage'] as $key) {
			$text = $this->text(value: ($form[$key] ?? null));
			if ($text !== '') {
				$action[$key] = $text;
			}
		}

		return $action;
	}//end withFormTexts()

	/**
	 * Whether a value is a non-empty list of field names.
	 *
	 * @param mixed $fields The value.
	 *
	 * @return bool
	 */
	private function isFieldList(mixed $fields): bool {
		return is_array($fields) === true && $fields !== [] && array_filter($fields, 'is_string') === $fields;
	}//end isFieldList()

	/**
	 * The icon the start tile draws before its label (portaliq board
	 * MyOverview, "Wat kan ik regelen"): the case type's `portalStart.icon`, a
	 * name of portaliq's task-tile family, and `portalStart.iconPath`, its own
	 * path on the 24 grid. Portaliq checks both again; an empty value is left
	 * out.
	 *
	 * @param array<string, mixed> $start The case type's portalStart.
	 *
	 * @return array<string, string> `icon`, `iconPath`, both or neither.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-every-start-point-has-a-page-and-a-tile-on-the-overview-req-rsp-001
	 */
	private function iconOf(array $start): array {
		$out = [];
		foreach (['icon', 'iconPath'] as $key) {
			$value = $this->text(value: ($start[$key] ?? null));
			if ($value !== '') {
				$out[$key] = $value;
			}
		}

		return $out;
	}//end iconOf()

	/**
	 * A configured text, trimmed, or ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
