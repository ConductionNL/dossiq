<?php

/**
 * What dossiq puts on the portal's theme pages.
 *
 * Portaliq draws a theme page per life domain (life-domain-theme-pages) from
 * the collections and actions tagged with its slug. Per theme dossiq declares
 * the resident's cases of that domain, the requests on those cases, and the
 * filings that start a case of that domain. A case belongs to a theme through
 * its case type (`portalTheme`, else `issuesPermit.theme`), which dossiq
 * copies onto the case and onto each request for completion; the collections
 * read that field. Which case type a filing opens is configuration
 * (`portal_filing_case_types`); a filing whose case type the instance does
 * not have is not offered.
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
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The theme collections and filings of the resident's portal.
 *
 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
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
	 * The filings per theme: the action id (the key of `portal_filing_case_types`),
	 * its label and the line under it, as board ThemeOverview words them.
	 *
	 * @var array<string, array<int, array{id: string, label: string, summary: string, title: string, description: string}>>
	 */
	private const FILINGS = [
		self::PARKING => [
			[
				'id' => 'applyParkingPermit',
				'label' => 'Parkeervergunning aanvragen',
				'summary' => 'Voor bewoners en bedrijven in de binnenstad.',
				'title' => 'Voor welke auto vraagt u de vergunning aan?',
				'description' => 'Uw kenteken en uw adres',
			],
			[
				'id' => 'buyVisitorHours',
				'label' => 'Bezoekersuren kopen',
				'summary' => 'Koop extra uren voor uw bezoek bij uw bezoekersvergunning.',
				'title' => 'Hoeveel uren wilt u erbij?',
				'description' => 'Een toelichting, als u die wilt geven',
			],
		],
	];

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
	 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
	 */
	public function collections(array $cases, array $questions): array {
		$collections = [];
		foreach (array_keys(self::FILINGS) as $theme) {
			$collections[] = $this->narrowed(collection: $cases, theme: $theme, id: $theme.'Zaken', label: 'Mijn zaken over '.$theme);
			$collections[] = $this->narrowed(collection: $questions, theme: $theme, id: $theme.'Taken', label: 'Wat moet ik regelen');
		}

		return $collections;
	}//end collections()

	/**
	 * Per theme, the filings that start a case of that domain whose case type the instance has.
	 *
	 * @param array<string, string> $caseTypes The case type uuid each filing opens, by action id.
	 * @param array<string, mixed>  $filing    What every resident filing that opens a case shares.
	 *
	 * @return array<int, array<string, mixed>> The actions.
	 *
	 * @spec openspec/changes/portal-parking-theme-collections/specs/portal-contribution/spec.md
	 */
	public function actions(array $caseTypes, array $filing): array {
		$actions = [];
		foreach (self::FILINGS as $theme => $declared) {
			foreach ($declared as $entry) {
				$caseType = trim((string)($caseTypes[$entry['id']] ?? ''));
				if ($caseType !== '') {
					$actions[] = $this->filingAction(entry: $entry, theme: $theme, caseType: $caseType, filing: $filing);
				}
			}
		}

		return $actions;
	}//end actions()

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

	/**
	 * A filing that opens a case of the configured case type, on the theme page.
	 *
	 * @param array{id: string, label: string, summary: string, title: string, description: string} $entry    The filing.
	 * @param string                                                                                $theme    The theme slug.
	 * @param string                                                                                $caseType The case type uuid.
	 * @param array<string, mixed>                                                                  $filing   What every resident filing shares.
	 *
	 * @return array<string, mixed>
	 */
	private function filingAction(array $entry, string $theme, string $caseType, array $filing): array {
		return [
			'id' => $entry['id'],
			'type' => 'create',
			'label' => $entry['label'],
			'summary' => $entry['summary'],
			'theme' => $theme,
			...$filing,
			'fields' => ['title', 'description', 'attachments'],
			// Stamped server-side, like every filing's.
			'defaults' => ['caseType' => $caseType, 'intakeChannel' => 'website'],
			'requiredFields' => ['title'],
			'fieldConfigs' => [
				'title' => ['label' => $entry['title']],
				'description' => ['label' => $entry['description'], 'size' => 'large'],
				'attachments' => ['label' => 'Stukken die u meestuurt'],
			],
			'successMessage' => 'Wij hebben uw aanvraag ontvangen. U vindt hem onder Mijn zaken.',
		];
	}//end filingAction()
}//end class
