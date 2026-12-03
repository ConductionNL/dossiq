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
		$id = trim((string)($caseType['id'] ?? ($caseType['@self']['id'] ?? '')));
		$identifier = trim((string)($caseType['identifier'] ?? ''));
		$label = $this->text(value: ($start['label'] ?? null));
		$summary = $this->text(value: ($start['summary'] ?? null));
		if ($id === '' || $identifier === '' || $label === '' || $summary === '') {
			return null;
		}

		$titleLabel = $this->text(value: ($start['titleLabel'] ?? null));
		if ($titleLabel === '') {
			$titleLabel = self::TITLE_LABEL;
		}

		$descriptionLabel = $this->text(value: ($start['descriptionLabel'] ?? null));
		if ($descriptionLabel === '') {
			$descriptionLabel = self::DESCRIPTION_LABEL;
		}

		$action = [
			'id' => self::idOf(identifier: $identifier),
			'type' => 'create',
			'label' => $label,
			'summary' => $summary,
			...$filing,
			'fields' => ['title', 'description', 'attachments'],
			// Stamped server-side, like every filing's.
			'defaults' => ['caseType' => $id, 'intakeChannel' => 'website'],
			'requiredFields' => ['title'],
			'fieldConfigs' => [
				'title' => ['label' => $titleLabel],
				'description' => ['label' => $descriptionLabel, 'size' => 'large'],
				'attachments' => ['label' => 'Stukken die u meestuurt'],
			],
			'successMessage' => 'Wij hebben uw aanvraag ontvangen. U vindt hem onder Mijn zaken.',
		];
		$theme = (new CaseTypeTheme())->themeOf(caseType: $caseType);
		if ($theme !== null) {
			$action['theme'] = $theme;
		}

		return $action + $this->iconOf(start: $start);
	}//end action()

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
