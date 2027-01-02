<?php

/**
 * Dossiq Evidence Metadata Service.
 *
 * Pure-logic helper that validates and enriches field-evidence metadata on the
 * server side: it builds the EXIF UserComment context block embedded in photos,
 * classifies GPS accuracy (good / poor / sensorless fallback to case address),
 * enforces the client-side photo compression target, and derives the AVG/GDPR
 * sensitivity default. The actual blob compression and EXIF writing happen in
 * the PWA client; this service is the server-side contract and validator.
 *
 * Contains no I/O; persistence of fieldEvidence objects is the caller's job.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\EvidenceMetadataServiceInterface;
use Override;

/**
 * Validates and enriches offline field-evidence metadata.
 *
 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
 *
 * @psalm-suppress UnusedClass
 */
class EvidenceMetadataService implements EvidenceMetadataServiceInterface {
	/**
	 * GPS accuracy threshold (metres) above which a warning is raised.
	 */
	public const GPS_ACCURACY_WARN_THRESHOLD = 50.0;

	/**
	 * GPS quality: accurate fix within the threshold.
	 */
	public const GPS_QUALITY_GOOD = 'good';

	/**
	 * GPS quality: a fix worse than the warning threshold.
	 */
	public const GPS_QUALITY_POOR = 'poor';

	/**
	 * GPS quality: no sensor fix; fell back to the case address.
	 */
	public const GPS_QUALITY_SENSORLESS = 'sensorless';

	/**
	 * Maximum compressed photo size in bytes (2 MB).
	 */
	public const MAX_PHOTO_BYTES = (2 * 1024 * 1024);

	/**
	 * Maximum voice-memo duration in seconds (5 minutes).
	 */
	public const MAX_VOICE_MEMO_SECONDS = 300;

	/**
	 * Classify a GPS reading and resolve the effective location.
	 *
	 * When no sensor reading is available, falls back to the supplied case
	 * address coordinates and flags the result as sensorless. A reading worse
	 * than the warning threshold is flagged poor but still used.
	 *
	 * @param array{lat?: float, lon?: float, accuracy?: float}|null $reading The sensor reading, or null.
	 * @param array{lat?: float, lon?: float}|null $caseAddress Fallback case-address coordinates.
	 *
	 * @return array{
	 *     quality: string,
	 *     warning: string|null,
	 *     location: array{lat: float|null, lon: float|null, accuracy: float|null, source: string}
	 * }
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-7
	 */
	public function classifyGps(?array $reading, ?array $caseAddress = null): array {
		// No sensor reading at all: fall back to the case address silently.
		if ($reading === null
			|| isset($reading['lat']) === false
			|| isset($reading['lon']) === false
		) {
			return $this->sensorlessFix(caseAddress: $caseAddress);
		}

		return $this->sensorFix(reading: $reading);
	}//end classifyGps()

	/**
	 * The fix of a capture without a sensor reading: the case address, if any.
	 *
	 * @param array{lat?: float, lon?: float}|null $caseAddress Fallback case-address coordinates.
	 *
	 * @return array{
	 *     quality: string,
	 *     warning: string|null,
	 *     location: array{lat: float|null, lon: float|null, accuracy: float|null, source: string}
	 * }
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-7
	 */
	private function sensorlessFix(?array $caseAddress): array {
		return [
			'quality' => self::GPS_QUALITY_SENSORLESS,
			'warning' => null,
			'location' => [
				'lat' => ($caseAddress['lat'] ?? null),
				'lon' => ($caseAddress['lon'] ?? null),
				'accuracy' => null,
				'source' => self::GPS_QUALITY_SENSORLESS,
			],
		];
	}//end sensorlessFix()

	/**
	 * The fix of a sensor reading, flagged poor when its accuracy is over the warning threshold.
	 *
	 * @param array{lat: float, lon: float, accuracy?: float} $reading The sensor reading.
	 *
	 * @return array{
	 *     quality: string,
	 *     warning: string|null,
	 *     location: array{lat: float|null, lon: float|null, accuracy: float|null, source: string}
	 * }
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-7
	 */
	private function sensorFix(array $reading): array {
		$accuracy = ((float)($reading['accuracy'] ?? 0.0));
		$quality = self::GPS_QUALITY_GOOD;
		$warning = null;

		if ($accuracy > self::GPS_ACCURACY_WARN_THRESHOLD) {
			$quality = self::GPS_QUALITY_POOR;
			$warning = sprintf(
				'Locatie onnauwkeurig (±%dm) — wacht op beter signaal of voeg handmatig adres toe',
				(int)round($accuracy)
			);
		}

		return [
			'quality' => $quality,
			'warning' => $warning,
			'location' => [
				'lat' => ((float)$reading['lat']),
				'lon' => ((float)$reading['lon']),
				'accuracy' => $accuracy,
				'source' => 'sensor',
			],
		];
	}//end sensorFix()

	/**
	 * Build the EXIF UserComment context block embedded in captured photos.
	 *
	 * The block links the photo back to the inspector, case, device and
	 * checklist template for chain-of-evidence purposes. BSN or other special
	 * category identifiers are never included here.
	 *
	 * @param array<string, string> $context The contextual references (inspectorRef, caseRef, deviceId, checklistTemplateRef).
	 * @param string|null $capturedAt ISO-8601 capture timestamp (defaults to now).
	 *
	 * @return array<string, string> The EXIF context map.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	public function buildExifContext(array $context, ?string $capturedAt = null): array {
		return [
			'inspectorId' => ((string)($context['inspectorRef'] ?? '')),
			'caseRef' => ((string)($context['caseRef'] ?? '')),
			'deviceId' => ((string)($context['deviceId'] ?? '')),
			'checklistTemplateRef' => ((string)($context['checklistTemplateRef'] ?? '')),
			'capturedAt' => ($capturedAt ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM)),
		];
	}//end buildExifContext()

	/**
	 * Validate that a compressed photo meets the size target.
	 *
	 * @param int $byteSize The compressed photo size in bytes.
	 *
	 * @return bool True when within the 2 MB target.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	public function isPhotoWithinTarget(int $byteSize): bool {
		return $byteSize > 0 && $byteSize <= self::MAX_PHOTO_BYTES;
	}//end isPhotoWithinTarget()

	/**
	 * Validate that a voice memo does not exceed the maximum duration.
	 *
	 * @param int $durationSeconds The recorded duration in seconds.
	 *
	 * @return bool True when within the 5-minute limit.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-9
	 */
	public function isVoiceMemoWithinLimit(int $durationSeconds): bool {
		return $durationSeconds > 0 && $durationSeconds <= self::MAX_VOICE_MEMO_SECONDS;
	}//end isVoiceMemoWithinLimit()

	/**
	 * Build a normalized fieldEvidence payload for an offline capture.
	 *
	 * Applies sane defaults: a voice_memo starts with transcriptionStatus
	 * "pending"; all other types are "not_applicable". The sensitivity level
	 * defaults to "internal" unless explicitly overridden.
	 *
	 * @param string               $inspectionRef The owning inspection.
	 * @param string               $type          One of photo/voice_memo/document/sketch.
	 * @param array<string, mixed> $extra         Additional fields (localBlobRef, tags, etc.).
	 * @param array<string, mixed> $position      The sensor reading as `gpsReading` (lat, lon, accuracy) and the
	 *                                            fallback for sensorless GPS as `caseAddress` (lat, lon); either
	 *                                            null or absent when there is none.
	 *
	 * @return array<string, mixed> The fieldEvidence payload.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	#[Override]
	public function buildEvidencePayload(string $inspectionRef, string $type, array $extra = [], array $position = []): array {
		$this->refuseCaptureOverItsLimit(type: $type, extra: $extra);

		$gps = $this->classifyGps(reading: ($position['gpsReading'] ?? null), caseAddress: ($position['caseAddress'] ?? null));
		$payload = ['inspectionRef' => $inspectionRef] + $this->capturePayload(type: $type, extra: $extra);

		return $this->withGpsLocation(payload: $payload, gps: $gps);
	}//end buildEvidencePayload()

	/**
	 * The capture fields of a fieldEvidence payload, after its inspectionRef.
	 *
	 * @param string               $type  One of photo/voice_memo/document/sketch.
	 * @param array<string, mixed> $extra Additional fields (localBlobRef, tags, etc.).
	 *
	 * @return array<string, mixed> The payload fields from `type` on.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function capturePayload(string $type, array $extra): array {
		$transcriptionStatus = $this->transcriptionStatusFor(type: $type);

		$capturedAt = ($extra['capturedAt'] ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM));

		return [
			'type' => $type,
			'localBlobRef' => ((string)($extra['localBlobRef'] ?? '')),
			'cloudUrl' => null,
			'capturedAt' => $capturedAt,
			'transcription' => null,
			'transcriptionStatus' => $transcriptionStatus,
			'tags' => ($extra['tags'] ?? []),
			'sensitivityLevel' => ((string)($extra['sensitivityLevel'] ?? 'internal')),
		];
	}//end capturePayload()

	/**
	 * The transcription status a new capture starts with.
	 *
	 * @param string $type One of photo/voice_memo/document/sketch.
	 *
	 * @return string "pending" for a voice memo, "not_applicable" otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function transcriptionStatusFor(string $type): string {
		$transcriptionStatus = 'not_applicable';
		if ($type === 'voice_memo') {
			$transcriptionStatus = 'pending';
		}

		return $transcriptionStatus;
	}//end transcriptionStatusFor()

	/**
	 * The payload with its gpsLocation block, when the fix has coordinates.
	 *
	 * @param array<string, mixed> $payload The fieldEvidence payload, with its capture timestamp as `capturedAt`.
	 * @param array<string, mixed> $gps     The classified GPS fix.
	 *
	 * @return array<string, mixed> The fieldEvidence payload.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function withGpsLocation(array $payload, array $gps): array {
		// 🔴 A SENSORLESS CAPTURE WITH NO FALLBACK CARRIES NO LOCATION AT ALL.
		// classifyGps() answers `lat: null, lon: null` when the device had no
		// fix and no case address was passed, and this method wrote that block
		// out as it stood. The schema declares lat and lon as numbers, so the
		// nulls either fail validation or land as zeroes, and a photo at 0,0
		// is a photo in the Gulf of Guinea. An absent block says the honest
		// thing: nobody knows where this was taken.
		if ($gps['location']['lat'] !== null && $gps['location']['lon'] !== null) {
			$payload['gpsLocation'] = [
				'lat' => $gps['location']['lat'],
				'lon' => $gps['location']['lon'],
				'accuracy' => $gps['location']['accuracy'],
				'timestamp' => $payload['capturedAt'],
			];
		}

		return $payload;
	}//end withGpsLocation()

	/**
	 * Refuse a capture that is over the limit declared for its kind.
	 *
	 * A photo over the compression target and a memo over five minutes are
	 * different things to fix, so they carry different sentences: one message
	 * over both helps neither.
	 *
	 * @param string               $type  The kind of capture.
	 * @param array<string, mixed> $extra What the device sent with it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the capture is over its limit.
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function refuseCaptureOverItsLimit(string $type, array $extra): void {
		if ($this->isPhotoOverTarget(type: $type, extra: $extra) === true) {
			throw new InvalidArgumentException('Photo size exceeds 2 MB compression target');
		}

		if ($this->isVoiceMemoOverLimit(type: $type, extra: $extra) === true) {
			throw new InvalidArgumentException('Voice memo duration exceeds 5-minute limit');
		}
	}//end refuseCaptureOverItsLimit()

	/**
	 * Whether the capture is a photo that reports a size over the compression target.
	 *
	 * @param string               $type  The kind of capture.
	 * @param array<string, mixed> $extra What the device sent with it.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function isPhotoOverTarget(string $type, array $extra): bool {
		return $type === 'photo' && isset($extra['byteSize']) === true
			&& $this->isPhotoWithinTarget(byteSize: (int)$extra['byteSize']) === false;
	}//end isPhotoOverTarget()

	/**
	 * Whether the capture is a voice memo that reports a duration over the limit.
	 *
	 * @param string               $type  The kind of capture.
	 * @param array<string, mixed> $extra What the device sent with it.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-13-mobiel-inspectie-offline/tasks.md#task-8
	 */
	private function isVoiceMemoOverLimit(string $type, array $extra): bool {
		return $type === 'voice_memo' && isset($extra['durationSeconds']) === true
			&& $this->isVoiceMemoWithinLimit(durationSeconds: (int)$extra['durationSeconds']) === false;
	}//end isVoiceMemoOverLimit()
}//end class
