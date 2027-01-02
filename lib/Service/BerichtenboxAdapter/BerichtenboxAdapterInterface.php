<?php

/**
 * Dossiq Berichtenbox Adapter Interface.
 *
 * Contract for Mijn Overheid Berichtenbox API adapter implementations.
 *
 * @category Interface
 * @package  OCA\Dossiq\Service\BerichtenboxAdapter
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/berichtenbox-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\BerichtenboxAdapter;

/**
 * Interface for Mijn Overheid Berichtenbox API adapters.
 */
interface BerichtenboxAdapterInterface {
	/**
	 * Send a message to the Berichtenbox.
	 *
	 * @param DigitalPostLetter $letter The letter: recipient BSN, subject, plain text body, Bericht type code and optionally the attachment
	 *        (PDF content, base64), the category (`case-update` by default, `besluit` or `statutory`: opt-out-before-send) and the case reference.
	 *
	 * @return array Result with messageId, status
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/specs/case-message-opt-out/spec.md#requirement-digital-post-carries-a-category-to-integriq-req-coo-004
	 */
	public function sendMessage(DigitalPostLetter $letter): array;
}//end interface
