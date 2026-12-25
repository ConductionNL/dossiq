<?php

/**
 * OpenRegister's portal task seam, shared by the actions a portal party completes.
 *
 * The external inspection run and the external advice both complete a task
 * for a signed-in portal subject: they need the same seam, the same subject
 * built from the verified assertion, and the same check on its reference.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Service\Inspection\ExternalInspectionRunService;
use OCA\Dossiq\Service\SettingsService;

/**
 * Resolves the portal task seam and builds the portal subject it acts for.
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
final class PortalTaskSeam {

	/**
	 * The longest subject reference accepted.
	 *
	 * @var integer
	 */
	private const MAX_REF = 255;

	/**
	 * Constructor.
	 *
	 * @param SettingsService|null $settingsService Bridge to OpenRegister; without it there is no seam.
	 */
	public function __construct(
		private readonly ?SettingsService $settingsService = null,
	) {
	}//end __construct()

	/**
	 * OpenRegister's portal task seam, or null when OpenRegister or its portal classes are absent.
	 *
	 * @return object|null The seam.
	 *
	 * @spec openspec/changes/advice-onto-task/design.md
	 */
	public function tasks(): ?object {
		$classes = [ExternalInspectionRunService::SUBJECT, ExternalInspectionRunService::SUBJECT_CLAIMS, ExternalInspectionRunService::COMPLETION];
		foreach ($classes as $class) {
			if (class_exists($class) === false) {
				return null;
			}
		}

		return $this->settingsService?->getOpenRegisterClass(class: ExternalInspectionRunService::PORTAL_TASKS);
	}//end tasks()

	/**
	 * OpenRegister's portal subject for the verified claims.
	 *
	 * @param string               $ref    The subject reference.
	 * @param array<string, mixed> $claims The verified assertion claims.
	 *
	 * @return object The subject.
	 *
	 * @spec openspec/changes/advice-onto-task/design.md
	 */
	public function subject(string $ref, array $claims): object {
		$claimsClass  = ExternalInspectionRunService::SUBJECT_CLAIMS;
		$subjectClass = ExternalInspectionRunService::SUBJECT;

		return new $subjectClass(
			subjectRef: $ref,
			claims: new $claimsClass(
				audience: (string)($claims['audience'] ?? ''),
				organisation: (string)($claims['organisation'] ?? ''),
				trust: (string)($claims['trust'] ?? ''),
				jti: (string)($claims['jti'] ?? '')
			)
		);
	}//end subject()

	/**
	 * A usable subject reference, or null: non-empty, no whitespace, not over-long.
	 *
	 * @param string $value The reference.
	 *
	 * @return string|null The trimmed reference.
	 *
	 * @spec openspec/changes/advice-onto-task/design.md
	 */
	public function subjectRef(string $value): ?string {
		$ref = trim($value);
		if ($ref === '' || strlen($ref) > self::MAX_REF || preg_match('/\s/', $ref) === 1) {
			return null;
		}

		return $ref;
	}//end subjectRef()
}//end class
