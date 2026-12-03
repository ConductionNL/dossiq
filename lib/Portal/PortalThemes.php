<?php

/**
 * What dossiq puts on the portal's theme pages.
 *
 * Portaliq draws a theme page per life domain (life-domain-theme-pages) from
 * the collections and actions tagged with its slug. Per theme dossiq declares
 * the resident's cases of that domain and the requests on those cases. A case
 * belongs to a theme through its case type (`portalTheme`, else
 * `issuesPermit.theme`), which dossiq copies onto the case and onto each
 * request for completion; the collections read that field.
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
 * The theme collections of the resident's portal.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PortalThemes {

	/**
	 * The parking theme: the resident's permits, parking cases and requests.
	 */
	public const PARKING = 'parkeren';

	/**
	 * The field a case and a request carry their theme in.
	 */
	public const FIELD = 'portalTheme';

	/**
	 * The themes dossiq contributes collections for.
	 *
	 * @var array<int, string>
	 */
	public const THEMES = [self::PARKING];

	/**
	 * Per theme, the resident's cases of that domain and the requests on them.
	 *
	 * Each is the matching resident collection narrowed on the theme by a
	 * server-side `filter`, under its own id, tagged with the theme.
	 *
	 * @param array<string, mixed> $cases     The resident's case collection ("Mijn zaken").
	 * @param array<string, mixed> $questions The resident's requests for completion.
	 *
	 * @return array<int, array<string, mixed>> The collections.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function collections(array $cases, array $questions): array {
		$collections = [];
		foreach (self::THEMES as $theme) {
			$collections[] = $this->narrowed(collection: $cases, theme: $theme, id: $theme.'Zaken', label: 'Mijn zaken over '.$theme);
			$collections[] = $this->taskLine(
				collection: $this->narrowed(collection: $questions, theme: $theme, id: $theme.'Taken', label: 'Wat moet ik regelen')
			);
		}

		return $collections;
	}//end collections()

	/**
	 * A theme task names its case by title and number under it, and a payment
	 * what it asks, as board ThemeOverview writes it: "Parkeervergunning
	 * Lindelaan, zaak 2026-0061, € 38,50". Portaliq joins the subtitle fields
	 * that hold a value with a comma, writes a field inside its `template`
	 * and an amount in euros by its `format`.
	 *
	 * @param array<string, mixed> $collection The narrowed requests collection.
	 *
	 * @return array<string, mixed>
	 */
	private function taskLine(array $collection): array {
		$collection['subtitleFields'] = ['caseTitle', 'caseIdentifier', 'amountDue'];
		$collection['fieldConfigs'] = array_merge(
			(array)($collection['fieldConfigs'] ?? []),
			[
				'caseIdentifier' => ['label' => 'Zaak', 'template' => 'zaak {value}'],
				'amountDue'      => ['label' => 'Te betalen', 'format' => 'eur'],
			]
		);

		return $collection;
	}//end taskLine()

	/**
	 * A collection narrowed to one theme, under its own id and label.
	 *
	 * @param array<string, mixed> $collection The collection.
	 * @param string               $theme      The theme slug.
	 * @param string               $id         The new collection id.
	 * @param string               $label      The new label.
	 *
	 * @return array<string, mixed>
	 */
	private function narrowed(array $collection, string $theme, string $id, string $label): array {
		$collection['id'] = $id;
		$collection['label'] = $label;
		$collection['theme'] = $theme;
		$collection['filter'] = array_merge((array)($collection['filter'] ?? []), [self::FIELD => $theme]);
		unset($collection['intro']);

		return $collection;
	}//end narrowed()
}//end class
