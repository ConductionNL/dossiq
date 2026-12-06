<?php

/**
 * The portal form of a disclosure request: its fields, steps, choices and confirmation.
 *
 * The declaration both start actions of a disclosure request share (the
 * dossier variant and the general one in CitizenManifest), kept apart from
 * the manifest so each reads on its own.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The fields, steps, choices, draft and confirmation of the disclosure request form.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-resident-starts-a-woo-request-from-the-portal-req-portal-020
 */
final class DisclosureRequestPortalForm {

	/**
	 * What a Woo request asks, in the order the steps ask it. `collectionId`
	 * is not here: only the dossier variant carries it, and it is hidden.
	 */
	/**
	 * Where each Woo answer lands on the case: the subject and the question
	 * are the case's title and description, the rest is the request as sent.
	 */
	public const FIELD_MAP = [
		'onderwerp' => 'title',
		'omschrijving' => 'description',
		'periodeVan' => 'wooRequest.periodeVan',
		'periodeTot' => 'wooRequest.periodeTot',
		'documentSoorten' => 'wooRequest.documentSoorten',
		'toelichting' => 'wooRequest.toelichting',
		'verzoekerNaam' => 'wooRequest.verzoekerNaam',
		'verzoekerEmail' => 'wooRequest.verzoekerEmail',
		'verzoekerType' => 'wooRequest.verzoekerType',
	];

	public const FIELDS = [
		'onderwerp',
		'omschrijving',
		'periodeVan',
		'periodeTot',
		'documentSoorten',
		'toelichting',
		'verzoekerNaam',
		'verzoekerEmail',
		'verzoekerType',
	];

	/**
	 * The words of each field, from the mockup (DossiqWoo.dc.html).
	 *
	 * NO `required` HERE, on purpose. Portaliq takes a required marker from a
	 * written schema's own `required` list or from the action's
	 * `requiredFields`, and drops `required` on a field config in silence
	 * (REQ-SMF-023/024). A `required` written here would read as a promise the
	 * form does not keep. Only `onderwerp` is required, because it is the only
	 * one dossiq's own route refuses a request without; whether the other five
	 * should be refused there too is decision 0.1 of this change.
	 */
	public const FIELD_CONFIGS = [
		'onderwerp' => ['label' => 'Waar gaat uw verzoek over?'],
		'omschrijving' => ['label' => 'Welke informatie wilt u hebben?', 'size' => 'large'],
		// DATES ARE ASKED AS DATES: portaliq renders `input: date` as day,
		// month and year (REQ-SMF-003) and sends `jjjj-mm-dd`. As free text a
		// resident wrote "01-01-2026", which the route refused.
		'periodeVan' => ['label' => 'Vanaf welke datum zoekt u informatie?', 'input' => 'date'],
		'periodeTot' => ['label' => 'Tot en met welke datum?', 'input' => 'date'],
		// The answer cards, not a dropdown: `widget: choices` with the options
		// in `optionsProviders` below. Portaliq reads the options from there
		// and nowhere else, so a `choices` list written inline here is dropped
		// in silence (measured through its own resolvers).
		'documentSoorten' => ['label' => 'Welke documenten zoekt u?', 'widget' => 'choices'],
		'toelichting' => ['label' => 'Wilt u nog iets toelichten?', 'size' => 'large'],
		// Portaliq starts these two from the signed-in resident's own name
		// and e-mail address; the resident can still change them.
		'verzoekerNaam' => ['label' => 'Uw naam', 'prefill' => 'name'],
		'verzoekerEmail' => ['label' => 'Uw e-mailadres', 'prefill' => 'email'],
		'verzoekerType' => ['label' => 'U vraagt dit als', 'widget' => 'choices'],
	];

	/**
	 * Where the two multiple-choice fields get their options. The values are
	 * the ones `DisclosureRequestForm` accepts and the case keeps; the labels are
	 * what the resident reads.
	 */
	public const OPTIONS = [
		'documentSoorten' => [
			'type' => 'static',
			'options' => [
				['value' => 'besluiten', 'label' => 'Besluiten en vergunningen'],
				['value' => 'rapporten', 'label' => 'Rapporten en adviezen'],
				['value' => 'correspondentie', 'label' => 'E-mails en brieven'],
				['value' => 'alles', 'label' => 'Alles wat de gemeente hierover heeft'],
			],
		],
		'verzoekerType' => [
			'type' => 'static',
			'options' => [
				['value' => 'burger', 'label' => 'Inwoner'],
				['value' => 'journalist', 'label' => 'Journalist'],
				['value' => 'organisatie', 'label' => 'Organisatie'],
			],
		],
	];

	/**
	 * The three steps of the request, as the portal boards draw them. Every
	 * field of `WOO_FIELDS` sits in exactly one of them, which is what
	 * portaliq requires to keep a step at all, and the last one reviews the
	 * answers instead of asking for more. The first step asks the request
	 * itself, the period and the kinds of document included.
	 */
	public const STEPS = [
		[
			'id' => 'vraag',
			'title' => 'Uw verzoek',
			'description' => 'Vertel ons welke informatie u zoekt. Hoe preciezer uw vraag, hoe sneller u antwoord krijgt.',
			'fields' => ['onderwerp', 'omschrijving', 'periodeVan', 'periodeTot', 'documentSoorten', 'toelichting'],
		],
		[
			'id' => 'gegevens',
			'title' => 'Uw gegevens',
			'description' => 'Wij gebruiken deze gegevens alleen voor uw verzoek.',
			'fields' => ['verzoekerNaam', 'verzoekerEmail', 'verzoekerType'],
		],
		['id' => 'controleren', 'title' => 'Controleren en versturen', 'review' => true],
	];

	/**
	 * Save and come back: portaliq keeps the answers per signed-in resident
	 * for this many days and says so in the form. Dossiq stores nothing until
	 * the request is sent, so a draft never becomes a case, never starts a
	 * term and never reaches a handler's queue.
	 */
	public const DRAFT = ['retentionDays' => 30];

	/**
	 * What the resident reads once the request is in. `{identifier}`,
	 * `{termStartsDay}` and `{deadlineDay}` come from the answer the route
	 * gives (decision 179: the case is stamped inside its create), the dates as
	 * a letter writes them ("14 oktober 2026", WrittenCase). A sentence whose
	 * placeholder has no value is left out, so a case whose deadline is not
	 * computed yet promises no date.
	 */
	public const CONFIRMATION = [
		'title' => 'Wij hebben uw Woo-verzoek ontvangen',
		'body' => 'Uw zaaknummer is {identifier}. Wij tellen de termijn vanaf {termStartsDay}. U krijgt uiterlijk op {deadlineDay} antwoord.',
		'next' => 'U vindt uw verzoek onder Zaken. U krijgt ook een ontvangstbevestiging in uw berichten.',
	];
}//end class
