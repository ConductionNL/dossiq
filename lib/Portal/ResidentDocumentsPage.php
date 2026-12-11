<?php

/**
 * Dossiq Resident Documents Page
 *
 * The page a resident reads every document of every case on, case by case,
 * as board frankendesk/PtDocuments lists them. It keeps out of the menu
 * (`menu: false`): a portal designed with it names `dossiq:mijnDocumenten` in
 * its own menu groups, every other portal leaves it out.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-may-read-the-documents-of-all-their-cases-on-one-page
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The resident's documents page.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-may-read-the-documents-of-all-their-cases-on-one-page
 */
class ResidentDocumentsPage {

	/**
	 * The page's id, as a portal names it (`dossiq:mijnDocumenten`).
	 *
	 * @var string
	 */
	public const ID = 'mijnDocumenten';

	/**
	 * Constructor.
	 *
	 * @param OverviewWords $words The portal words in the language of the call.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-may-read-the-documents-of-all-their-cases-on-one-page
	 */
	public function __construct(private readonly OverviewWords $words) {
	}//end __construct()

	/**
	 * The page: one documents block over the resident's cases, for each case,
	 * titled by its title and numbered by its identifier.
	 *
	 * @param string                $group  The page group.
	 * @param array<string, string> $labels The label per page id; a deployment may name the page its own way.
	 *
	 * @return array<string, mixed> The page.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-resident-may-read-the-documents-of-all-their-cases-on-one-page
	 */
	public function page(string $group, array $labels): array {
		return [
			'id'     => self::ID,
			'label'  => ($labels[self::ID] ?? $this->words->say(name: 'documentsPage')),
			'group'  => $group,
			'menu'   => false,
			'blocks' => [
				[
					'type'           => 'documents',
					'collection'     => 'mijnZaken',
					'eachRecord'     => true,
					'titleFields'    => ['title'],
					'subtitleFields' => ['identifier'],
				],
			],
		];
	}//end page()
}//end class
