<?php

/**
 * Dossiq Vendor Render Recorder
 *
 * A decision template on a vendor engine (`vendor:<sourceSlug>`) is rendered
 * by a document vendor through filinq and integriq, and that render is
 * asynchronous: filinq answers `pending` with the vendor's job id, and the
 * beschikking is composed with that job id and no document yet. Once the
 * vendor delivers, filinq files the document and announces the outcome
 * (VendorRenderSettledEvent). This recorder writes that outcome onto the
 * beschikking of the case that waits on the job: the file and its checksum,
 * or the reason the vendor gave. A job no beschikking waits on is ignored.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Beschikking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Beschikking;

/**
 * Writes a settled vendor render onto the beschikking that waits on it.
 *
 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
 */
class VendorRenderRecorder {

	/**
	 * The composition state while the vendor renders.
	 *
	 * @var string
	 */
	public const PENDING = 'pending';

	/**
	 * The composition state once the vendor's document is filed.
	 *
	 * @var string
	 */
	public const GENERATED = 'generated';

	/**
	 * The composition state when the vendor did not deliver.
	 *
	 * @var string
	 */
	public const FAILED = 'failed';

	/**
	 * Constructor.
	 *
	 * @param BeschikkingRepository $repository Beschikking persistence.
	 */
	public function __construct(
		private readonly BeschikkingRepository $repository,
	) {
	}//end __construct()

	/**
	 * Record a settled vendor render on the beschikking of its case.
	 *
	 * @param array{caseId: string, jobId: string, status: string, fileId: int|null, checksumSha256: string|null, error: string} $outcome The settled render.
	 *
	 * @return boolean True when a beschikking waited on the job and was written.
	 *
	 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
	 */
	public function record(array $outcome): bool {
		if ($outcome['caseId'] === '' || $outcome['jobId'] === '') {
			return false;
		}

		$decision = $this->waitingOn(caseId: $outcome['caseId'], jobId: $outcome['jobId']);
		if ($decision === null) {
			return false;
		}

		$decision['compositeContent'] = $this->settled(composition: (array)$decision['compositeContent'], outcome: $outcome);
		$this->repository->save(decision: $decision);

		return true;
	}//end record()

	/**
	 * The beschikking of a case whose composition waits on this vendor job.
	 *
	 * @param string $caseId The case.
	 * @param string $jobId  The vendor job id.
	 *
	 * @return array<string, mixed>|null The beschikking, null when none waits on it.
	 *
	 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
	 */
	private function waitingOn(string $caseId, string $jobId): ?array {
		foreach ($this->repository->findByCase(caseId: $caseId) as $decision) {
			$composition = ($decision['compositeContent'] ?? null);
			if (is_array($composition) === true
				&& ($composition['vendorJobId'] ?? null) === $jobId
				&& ($composition['status'] ?? null) === self::PENDING
			) {
				return $decision;
			}
		}

		return null;
	}//end waitingOn()

	/**
	 * The composition once the vendor settled.
	 *
	 * @param array<string, mixed>                                                                                       $composition The pending composition.
	 * @param array{caseId: string, jobId: string, status: string, fileId: int|null, checksumSha256: string|null, error: string} $outcome     The settled render.
	 *
	 * @return array<string, mixed> The settled composition.
	 *
	 * @spec openspec/changes/decision-templates-render-through-a-vendor/specs/beschikking-generatie/spec.md
	 */
	private function settled(array $composition, array $outcome): array {
		if ($outcome['status'] === self::GENERATED && $outcome['fileId'] !== null) {
			$composition['status'] = self::GENERATED;
			$composition['fileId'] = (string)$outcome['fileId'];
			$composition['checksumSha256'] = (string)($outcome['checksumSha256'] ?? '');
			unset($composition['error']);

			return $composition;
		}

		// Anything else is no document: the vendor's reason is kept, and the
		// beschikking stays without a file rather than being given one.
		$composition['status'] = self::FAILED;
		$composition['error'] = $outcome['error'];

		return $composition;
	}//end settled()
}//end class
