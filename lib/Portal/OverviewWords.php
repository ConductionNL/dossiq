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

use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCP\L10N\IFactory;
use Throwable;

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
		// The column and detail labels of the resident's case collections.
		'caseNumber'        => ['Case number', 'Zaaknummer'],
		'caseSubject'       => ['Subject', 'Onderwerp'],
		'caseStatus'        => ['Status', 'Status'],
		'caseOutcome'       => ['Outcome', 'Uitkomst'],
		'caseStartedOn'     => ['Started on', 'Gestart op'],
		'caseReadyBy'       => ['Ready by', 'Uiterlijk klaar op'],
		'caseTermFrom'      => ['Term runs from', 'Termijn loopt vanaf'],
		'caseOutsideHours'  => ['Received outside office hours', 'Ontvangen buiten kantoortijd'],
		'caseHandledBy'     => ['Handled by', 'Behandeld door'],
		'caseStatusNote'    => ['About the status', 'Toelichting op de status'],
		'caseOutcomeNote'   => ['About the outcome', 'Toelichting op de uitkomst'],
		'caseEndDate'       => ['End date', 'Einddatum'],
		'caseDecisionDue'   => ['Decision expected on', 'Verwacht besluit op'],
		'caseReceivedOn'    => ['Received on', 'Ontvangen op'],
		'casePublishedDoc'  => ['Published decision', 'Gepubliceerd besluit'],
		// The resident's case page: its blocks and the case list's name.
		'caseTasks'         => ['Your tasks for this case', 'Uw taken bij deze zaak'],
		'caseDetails'       => ['Details of your case', 'Gegevens'],
		'caseDocuments'     => ['Documents of your case', 'Stukken'],
		'caseWrite'         => ['Write a message', 'Bericht sturen'],
		'myCases'           => ['My cases', 'Mijn zaken'],
		'documentsPage'     => ['Documents', 'Documenten'],
		// The turn words on a resident's case tag (CitizenCaseCollection::TURN_WORDS).
		'caseWaitsForYou'   => ['Waiting for you', 'Wacht op u'],
		'caseInProgress'    => ['In progress', 'In behandeling'],
		// The resident's message forms (PortalConversation, the answer form).
		'replySend'         => ['Send a reply', 'Antwoorden'],
		'replyAnswer'       => ['Reply', 'Beantwoorden'],
		'replyYourAnswer'   => ['Your answer', 'Uw antwoord'],
		'replyMessage'      => ['Your message', 'Uw bericht'],
		'replyAttachments'  => ['Attachments', 'Bijlagen'],
		'replyWhichCase'    => ['Which case is your message about?', 'Over welke zaak gaat uw bericht?'],
		'askAboutCase'      => ['Ask a question about this case', 'Stel een vraag over deze zaak'],
		'askWhat'           => ['What would you like to know?', 'Wat wilt u weten?'],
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
	 * Collections with their own, column and detail labels in the language of
	 * the call: each label is written in Dutch, and one that is a word here reads
	 * in the call's language; any other stays as written.
	 *
	 * @param array<int|string, mixed> $collections The collections.
	 *
	 * @return array<int|string, mixed> The collections, labels spoken.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function collectionsSpoken(array $collections): array {
		foreach ($collections as $key => $collection) {
			if (is_array($collection) === true) {
				$collections[$key] = $this->collectionSpoken(collection: $collection);
			}
		}

		return $collections;
	}//end collectionsSpoken()

	/**
	 * One collection with its own, column and detail labels spoken.
	 *
	 * @param array<int|string, mixed> $collection The collection.
	 *
	 * @return array<int|string, mixed> The collection, labels spoken.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function collectionSpoken(array $collection): array {
		if (is_string(($collection['label'] ?? null)) === true) {
			$collection['label'] = $this->sayWritten(written: $collection['label']);
		}

		foreach (['columns', 'fieldConfigs'] as $part) {
			if (is_array(($collection[$part] ?? null)) === true) {
				$collection[$part] = $this->fieldsSpoken(fields: $collection[$part]);
			}
		}

		foreach (($collection['valueLabels'] ?? []) as $field => $words) {
			if (is_array($words) === true) {
				$collection['valueLabels'][$field] = $this->wordsSpoken(words: $words);
			}
		}

		return $collection;
	}//end collectionSpoken()

	/**
	 * Columns or detail fields with their label and value labels spoken.
	 *
	 * @param array<int|string, mixed> $fields The columns or fields.
	 *
	 * @return array<int|string, mixed> The fields, labels spoken.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function fieldsSpoken(array $fields): array {
		foreach ($fields as $at => $field) {
			if (is_array($field) === false) {
				continue;
			}

			if (is_string(($field['label'] ?? null)) === true) {
				$fields[$at]['label'] = $this->sayWritten(written: $field['label']);
			}

			if (is_array(($field['valueLabels'] ?? null)) === true) {
				$fields[$at]['valueLabels'] = $this->wordsSpoken(words: $field['valueLabels']);
			}
		}

		return $fields;
	}//end fieldsSpoken()

	/**
	 * Actions with their own and their fields' labels in the language of the
	 * call. An action is written like a collection (a `label`, `fieldConfigs`
	 * with a `label` each), so the same rule applies: a label that is a word
	 * here reads in the call's language, any other stays as written.
	 *
	 * @param array<int|string, mixed> $actions The actions.
	 *
	 * @return array<int|string, mixed> The actions, labels spoken.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	public function actionsSpoken(array $actions): array {
		return $this->collectionsSpoken(collections: $actions);
	}//end actionsSpoken()

	/**
	 * A field's value words (`{value: word}`) in the language of the call; a word
	 * that is not one here, or not a string, stays as written.
	 *
	 * @param array<string, mixed> $words The words by value.
	 *
	 * @return array<string, mixed> The words.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-applicant-reads-the-case-in-the-portals-language
	 */
	private function wordsSpoken(array $words): array {
		foreach ($words as $value => $word) {
			if (is_string($word) === true) {
				$words[$value] = $this->sayWritten(written: $word);
			}
		}

		return $words;
	}//end wordsSpoken()

	/**
	 * Timeline entries in the language of the call: an entry whose fields carry
	 * `portalTranslations.<language>.message` reads that message; any other
	 * keeps the message as written. The translations map itself is not passed
	 * on to the portal.
	 *
	 * @param array<int, mixed> $entries The public entries, as the reader answered them.
	 *
	 * @return array<int, mixed> The entries, messages spoken.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-timeline-reads-in-the-portals-language
	 */
	public function entriesSpoken(array $entries): array {
		$language = $this->language();
		foreach ($entries as $at => $entry) {
			if (is_array($entry) === false || is_array(($entry['fields'][TimelineKindsInterface::TRANSLATIONS_FIELD] ?? null)) === false) {
				continue;
			}

			$translations = $entry['fields'][TimelineKindsInterface::TRANSLATIONS_FIELD];

			unset($entries[$at]['fields'][TimelineKindsInterface::TRANSLATIONS_FIELD]);
			$message = $this->translatedMessage(translations: $translations, language: $language);
			if ($message !== null) {
				$entries[$at]['message'] = $message;
			}
		}

		return $entries;
	}//end entriesSpoken()

	/**
	 * The public entries on one case in the language of the call, or [] when
	 * the timeline cannot be read.
	 *
	 * THE BOUNDARY OWNS THIS DECISION, AND IT IS MADE ONCE. The reader logs at
	 * warning and rethrows rather than reporting an empty timeline it did not
	 * establish. At the edge of a foreign app that renders our contribution, a
	 * timeline that could not be read must cost the citizen the history and
	 * not the page.
	 *
	 * @param CaseTimelineInterface $timeline The one reader of the public feed.
	 * @param string                $caseId   The case the subject is looking at.
	 *
	 * @return array<int, array<string, mixed>> The public entries, newest first.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function publicEntriesSpoken(CaseTimelineInterface $timeline, string $caseId): array {
		try {
			$entries = $timeline->publicEntries(caseId: $caseId);
		} catch (Throwable $e) {
			return [];
		}

		return $this->entriesSpoken(entries: $entries);
	}//end publicEntriesSpoken()

	/**
	 * The message for one language out of an entry's translations map, by the
	 * full language code first and then its primary subtag (`en_GB` -> `en`).
	 *
	 * @param array<mixed> $translations The entry's `portalTranslations`.
	 * @param string|null  $language     The language of the call, null when unknown.
	 *
	 * @return string|null The message, or null when that language has none.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-timeline-reads-in-the-portals-language
	 */
	private function translatedMessage(array $translations, ?string $language): ?string {
		if ($language === null) {
			return null;
		}

		$primary = strtolower(explode('_', str_replace('-', '_', $language))[0]);
		foreach ([$language, $primary] as $code) {
			$message = ($translations[$code]['message'] ?? null);
			if (is_string($message) === true && trim($message) !== '') {
				return $message;
			}
		}

		return null;
	}//end translatedMessage()

	/**
	 * The language of the call as dossiq's translations resolve it.
	 *
	 * @return string|null The language code, or null without translations.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-case-timeline-reads-in-the-portals-language
	 */
	private function language(): ?string {
		if ($this->l10n === null) {
			return null;
		}

		return $this->l10n->get('dossiq')->getLanguageCode();
	}//end language()
}//end class
