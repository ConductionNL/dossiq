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
		// The page labels and menu groups dossiq gives its portal pages.
		'residentGroup'   => ['My cases and requests', 'Mijn zaken en verzoeken'],
		'companyGroup'    => ['Your company', 'Uw bedrijf'],
		'yourCase'        => ['Your case', 'Uw zaak'],
		'yourPermit'      => ['Your permit', 'Uw vergunning'],
		'messagesPage'    => ['Messages', 'Berichten'],
		'myRequests'      => ['My requests', 'Mijn verzoeken'],
		'companyRequests' => ['Requests of your company', 'Verzoeken van uw bedrijf'],
		'companyCases'    => ['Open cases of your company', 'Lopende zaken van uw bedrijf'],
		'sharedCases'     => ['Shared cases', 'Gedeelde zaken'],
		// The case page's block headings (board Zaak).
		'caseTasks'       => ['Your tasks on this case', 'Uw taken bij deze zaak'],
		'caseDetails'     => ['Details of your case', 'Gegevens'],
		'caseDocuments'   => ['Documents of your case', 'Stukken'],
		// The case list's columns and the case detail's field labels.
		'myCases'         => ['My cases', 'Mijn zaken'],
		'caseNumber'      => ['Case number', 'Zaaknummer'],
		'subject'         => ['Subject', 'Onderwerp'],
		'outcome'         => ['Outcome', 'Uitkomst'],
		'startedOn'       => ['Started on', 'Gestart op'],
		'doneBy'          => ['Done by at the latest', 'Uiterlijk klaar op'],
		'termFrom'        => ['Term runs from', 'Termijn loopt vanaf'],
		'outsideHours'    => ['Received outside office hours', 'Ontvangen buiten kantoortijd'],
		'handledBy'       => ['Handled by', 'Behandeld door'],
		'statusNote'      => ['Status explanation', 'Toelichting op de status'],
		'outcomeNote'     => ['Outcome explanation', 'Toelichting op de uitkomst'],
		'endDate'         => ['End date', 'Einddatum'],
		'decisionOn'      => ['Decision expected on', 'Verwacht besluit op'],
		'receivedOn'      => ['Received on', 'Ontvangen op'],
		'decisionLink'    => ['Published decision', 'Gepubliceerd besluit'],
		// The turn words on a case tag.
		'waitsForYou'     => ['Waiting for you', 'Wacht op u'],
		'inProgress'      => ['In progress', 'In behandeling'],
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

	/**
	 * A label dossiq writes in Dutch (a page label, a menu group), in the
	 * language of the call: the word whose Dutch it is, else the label as
	 * written (a label a deployment chose itself).
	 *
	 * @param string $written The label as written.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-reads-in-the-portals-language
	 */
	public function sayWritten(string $written): string {
		foreach (self::WORDS as $name => $word) {
			if ($word[1] === $written) {
				return $this->say(name: $name);
			}
		}

		return $written;
	}//end sayWritten()

	/**
	 * Collections with the labels dossiq writes in Dutch in the language of the call:
	 * the collection's label, its columns, its field labels and its value words.
	 *
	 * @param array<int, array<string, mixed>> $collections The collections as declared.
	 *
	 * @return array<int, array<string, mixed>> The same collections, their words translated.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-page-reads-in-the-portals-language
	 */
	public function sayCollections(array $collections): array {
		return array_map(fn (array $collection): array => $this->sayCollection(collection: $collection), $collections);
	}//end sayCollections()

	/**
	 * One collection's written words in the language of the call.
	 *
	 * @param array<string, mixed> $collection The collection.
	 *
	 * @return array<string, mixed> The collection.
	 */
	private function sayCollection(array $collection): array {
		if (is_string($collection['label'] ?? null) === true) {
			$collection['label'] = $this->sayWritten(written: $collection['label']);
		}

		foreach (($collection['columns'] ?? []) as $index => $column) {
			if (is_string($column['label'] ?? null) === true) {
				$collection['columns'][$index]['label'] = $this->sayWritten(written: $column['label']);
			}
		}

		foreach (($collection['fieldConfigs'] ?? []) as $field => $config) {
			if (is_string($config['label'] ?? null) === true) {
				$collection['fieldConfigs'][$field]['label'] = $this->sayWritten(written: $config['label']);
			}

			if (is_array($config['valueLabels'] ?? null) === true) {
				$collection['fieldConfigs'][$field]['valueLabels'] = $this->sayAll(words: $config['valueLabels']);
			}
		}

		foreach (($collection['valueLabels'] ?? []) as $field => $words) {
			if (is_array($words) === true) {
				$collection['valueLabels'][$field] = $this->sayAll(words: $words);
			}
		}

		return $collection;
	}//end sayCollection()

	/**
	 * Every string in a map of words in the language of the call; other values stay.
	 *
	 * @param array<string, mixed> $words The words by value.
	 *
	 * @return array<string, mixed> The words.
	 */
	private function sayAll(array $words): array {
		foreach ($words as $value => $word) {
			if (is_string($word) === true) {
				$words[$value] = $this->sayWritten(written: $word);
			}
		}

		return $words;
	}//end sayAll()
}//end class
