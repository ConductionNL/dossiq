<?php

/**
 * Dossiq owed message.
 *
 * The message a declared moment owes the applicant: the case type that declares it,
 * the moment, the template and what the template needs beside the case.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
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
 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-an-inadmissible-verdict-ends-the-case-at-intake-req-dec-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use JsonSerializable;

/**
 * One message owed to the applicant, passed to ApplicantMessage::send with the case.
 *
 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-an-inadmissible-verdict-ends-the-case-at-intake-req-dec-02
 */
final class OwedMessage implements JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $caseType The effective case type row.
	 * @param string               $moment   The declared moment.
	 * @param string               $template The template to render.
	 * @param array<string, mixed> $context  What the template needs beside the case.
	 */
	public function __construct(
		public readonly array $caseType,
		public readonly string $moment,
		public readonly string $template,
		public readonly array $context = [],
	) {
	}//end __construct()

	/**
	 * The message as data, so a recorder or a log line shows what was owed.
	 *
	 * @return array{caseType: array<string, mixed>, moment: string, template: string, context: array<string, mixed>}
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md#requirement-an-inadmissible-verdict-ends-the-case-at-intake-req-dec-02
	 */
	public function jsonSerialize(): array {
		return [
			'caseType' => $this->caseType,
			'moment'   => $this->moment,
			'template' => $this->template,
			'context'  => $this->context,
		];
	}//end jsonSerialize()
}//end class
