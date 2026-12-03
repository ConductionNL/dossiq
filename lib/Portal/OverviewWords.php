<?php

/**
 * Dossiq Overview Words
 *
 * The words dossiq writes on the resident overview, in the language of the
 * contribution call. Portaliq forces the portal's language for that call, so
 * each word is asked of dossiq's own translations by its English key every
 * time, never kept. Without translations (a unit test) it reads Dutch, as the
 * overview read before it spoke the portal's language.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCP\L10N\IFactory;

/**
 * The resident overview's words in the language of the call.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
 */
class OverviewWords {

	/**
	 * Each word by name: the English source key and the Dutch the overview
	 * read before it spoke the portal's language.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const WORDS = [
		'overview'  => ['Overview', 'Overzicht'],
		'todo'      => ['What you still have to do', 'Wat u nog moet doen'],
		'addDoc'    => ['Add document', 'Document toevoegen'],
		'arrange'   => ['What can I arrange', 'Wat kan ik regelen'],
		'arrangeIt' => ['You can arrange this online right away.', 'Dit kunt u meteen online regelen.'],
		'cases'     => ['Open cases', 'Lopende zaken'],
		'messages'  => ['New messages', 'Nieuwe berichten'],
		'recent'    => ['Recent', 'Recent'],
	];

	/**
	 * Constructor.
	 *
	 * @param IFactory|null $l10n Dossiq's translations, asked on every call; null keeps the Dutch.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 */
	public function __construct(private readonly ?IFactory $l10n=null) {
	}//end __construct()

	/**
	 * One word in the language of the call: dossiq's translation of its
	 * English key, in Dutch without translations.
	 *
	 * @param string $name The word's name.
	 *
	 * @return string The word.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 */
	public function say(string $name): string {
		[$english, $dutch] = self::WORDS[$name];
		if ($this->l10n === null) {
			return $dutch;
		}

		return $this->l10n->get('dossiq')->t($english);
	}//end say()
}//end class
