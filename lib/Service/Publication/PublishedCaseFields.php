<?php

/**
 * Dossiq published case fields
 *
 * The stored names the publishing case type reads and writes, in one place.
 * The publisher classes in this namespace are generic (decision 182): they
 * publish "the case's decision", read "the request period" and write "the
 * case's publication state". Which stored fields carry those, and which
 * values mark a document withheld, is configuration of the case type that
 * publishes, today only `woo-verzoek` (register.d/81). The names are data:
 * cases and decisions already carry them, so renaming one needs a migration
 * of the stored rows, not an edit here alone.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

/**
 * The publishing case type's stored names (woo-verzoek).
 *
 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md#requirement-the-publish-endpoints-find-the-cases-woo-decision-req-wpi-005
 */
final class PublishedCaseFields {

	/**
	 * The case type whose stored names these are.
	 */
	public const CASE_TYPE = 'woo-verzoek';

	/**
	 * A decision row carrying this field is the case's publishable decision.
	 */
	public const DECISION_MARKER = 'wooSummary';

	/**
	 * On the decision: what the publisher recorded of its publication (`publicationId`, ...).
	 */
	public const DECISION_PUBLICATION = 'wooPublication';

	/**
	 * On the case: the publication state (ready, published, withdrawn).
	 */
	public const CASE_STATUS = 'wooPublicationStatus';

	/**
	 * On the case: the public link of the publication.
	 */
	public const CASE_URL = 'wooPublicationUrl';

	/**
	 * On the case: the sentence about what the publication withheld.
	 */
	public const CASE_WITHHELD_NOTE = 'wooWithheldNote';

	/**
	 * On the case: the request block (period asked for, source dossier).
	 */
	public const CASE_REQUEST = 'wooRequest';

	/**
	 * In the request block: the first day of the period asked for.
	 */
	public const REQUEST_PERIOD_FROM = 'periodeVan';

	/**
	 * In the request block: the last day of the period asked for.
	 */
	public const REQUEST_PERIOD_TO = 'periodeTot';

	/**
	 * In the request block: the resident's dossier the request was started from.
	 */
	public const REQUEST_SOURCE_COLLECTION = 'collectionId';

	/**
	 * An assessment classification that withholds the document in full.
	 */
	public const WITHHELD_VALUE = 'niet_openbaar';

	/**
	 * On an assessment: the grounds a document is withheld on.
	 */
	public const WITHHELD_GROUNDS = 'weigeringsgronden';

	/**
	 * The `publicationKind` of a publication made from this case type (C6).
	 */
	public const PUBLICATION_KIND = 'woo-besluit';

	/**
	 * The title of a publication whose case and decision have none, before the case id.
	 */
	public const UNTITLED_PREFIX = 'WOO-besluit ';

	/**
	 * Refusal reason: the case has no publishable decision.
	 */
	public const NO_DECISION = 'no_woo_decision';

	/**
	 * Refusal reason: the case has more than one publishable decision.
	 */
	public const SEVERAL_DECISIONS = 'several_woo_decisions';

	/**
	 * Setting: the OpenCatalogi catalog publications go to.
	 */
	public const SETTING_CATALOG_SLUG = 'woo_publication_catalog_slug';

	/**
	 * Setting: the register of the residents' source dossiers.
	 */
	public const SETTING_COLLECTION_REGISTER = 'woo_collection_register';

	/**
	 * Setting: the schema of the residents' source dossiers.
	 */
	public const SETTING_COLLECTION_SCHEMA = 'woo_collection_schema';
}//end class
