<?php

/**
 * A private label one person puts on a shared case.
 *
 * 🔴 IT IS NOT A SECOND STATUS. The case's own status is the one everybody
 * reads, the one reports group by and the one a flow branches on. A personal
 * stage is a note to self: it says "I am waiting on advice for this one",
 * visible to nobody else, changing nothing. The risk this design exists to
 * avoid is two people reading two different statuses off one case, so the case
 * page shows the case's status prominently and the personal stage as what it
 * is.
 *
 * WHY IT IS A PREFERENCE AND NOT AN OBJECT. An object is readable by anybody
 * the case is readable by, and it would carry an audit trail and appear in a
 * register export. A per-user preference cannot be read by another person
 * through any dossiq endpoint, cannot join a report, and disappears with the
 * account. That is exactly the privacy the requirement asks for, and it is a
 * property of where the data lives rather than of a filter somebody remembered
 * to write.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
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
 * @spec openspec/specs/my-work/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\PersonalStageServiceInterface;
use OCP\Config\IUserConfig;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Reads and writes one person's private stages.
 *
 * @spec openspec/specs/my-work/spec.md
 */
class PersonalStageService implements PersonalStageServiceInterface {
	/**
	 * The preference holding the map of case id to stage.
	 *
	 * @var string
	 */
	public const PREF_STAGES = 'personal_stages';

	/**
	 * How many stages one person may keep.
	 *
	 * A cap rather than unbounded growth: the preference is one row, and a
	 * handler who labels four hundred cases has a different problem than this
	 * feature solves.
	 *
	 * @var int
	 */
	public const MAX_STAGES = 200;

	/**
	 * How long a stage may be.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 60;

	/**
	 * Constructor.
	 *
	 * @param IUserConfig     $userConfig Per-user preferences.
	 * @param LoggerInterface $logger     Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	public function __construct(
		private readonly IUserConfig $userConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * This person's stage on one case.
	 *
	 * @param string $userId The reader. Their own, always: there is no
	 *                       parameter anywhere that reads somebody else's.
	 * @param string $caseId The case.
	 *
	 * @return string The stage, or an empty string when they set none.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function get(string $userId, string $caseId): string {
		return (string)($this->all(userId: $userId)[$caseId] ?? '');
	}//end get()

	/**
	 * Every stage this person set.
	 *
	 * @param string $userId The reader.
	 *
	 * @return array<string, string> Case id to stage.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function all(string $userId): array {
		try {
			$raw = $this->userConfig->getValueString($userId, AppIdentity::APP_ID, self::PREF_STAGES, '');
		} catch (InvalidArgumentException $e) {
			// Exactly what `getValueString` declares, and no more. A blanket
			// `Throwable` here swallowed a programming error as readily as a
			// malformed identifier and answered "you set no stages" either
			// way, which is the shape ServiceCatchReturnsNullTest counts.
			$this->logger->warning('Dossiq: the personal stages could not be read: ' . $e->getMessage());
			$raw = '';
		}

		return self::stagesOf(decoded: (new JsonPreference())->decode(raw: $raw));
	}//end all()

	/**
	 * The stages of a decoded preference: case id to a non-blank stage.
	 *
	 * @param array<mixed> $decoded The decoded preference.
	 *
	 * @return array<string, string> Case id to stage.
	 */
	private static function stagesOf(array $decoded): array {
		$stages = [];
		foreach ($decoded as $caseId => $stage) {
			if (is_string($caseId) === true && is_string($stage) === true && trim($stage) !== '') {
				$stages[$caseId] = $stage;
			}
		}

		return $stages;
	}//end stagesOf()

	/**
	 * Set, or clear, this person's stage on one case.
	 *
	 * @param string $userId The reader.
	 * @param string $caseId The case.
	 * @param string $stage  The stage, or an empty string to clear it.
	 *
	 * @return string The stage now stored.
	 *
	 * @spec openspec/specs/my-work/spec.md
	 */
	#[Override]
	public function set(string $userId, string $caseId, string $stage): string {
		$stage = self::clipped(stage: $stage);

		$this->store(userId: $userId, stages: self::withStage(stages: $this->all(userId: $userId), entry: ['caseId' => $caseId, 'stage' => $stage]));

		return $stage;
	}//end set()

	/**
	 * The stage trimmed and cut to the longest a stage may be.
	 *
	 * @param string $stage The stage as given.
	 *
	 * @return string The stage as stored.
	 */
	private static function clipped(string $stage): string {
		$stage = trim($stage);
		if (mb_strlen($stage) > self::MAX_LENGTH) {
			$stage = mb_substr($stage, 0, self::MAX_LENGTH);
		}

		return $stage;
	}//end clipped()

	/**
	 * Store the reader's stages.
	 *
	 * @param string                $userId The reader.
	 * @param array<string, string> $stages The stages, by case.
	 *
	 * @return void
	 */
	private function store(string $userId, array $stages): void {
		$this->userConfig->setValueString(
			$userId,
			AppIdentity::APP_ID,
			self::PREF_STAGES,
			json_encode($stages, JSON_THROW_ON_ERROR)
		);
	}//end store()

	/**
	 * The stages with this case's stage moved to the end, or dropped when cleared, keeping the newest ones.
	 *
	 * @param array<string, string>                $stages The reader's stages, by case.
	 * @param array{caseId: string, stage: string} $entry  The case and its stage, '' to clear it.
	 *
	 * @return array<string, string> The stages to store.
	 */
	private static function withStage(array $stages, array $entry): array {
		unset($stages[$entry['caseId']]);
		if ($entry['stage'] !== '') {
			$stages[$entry['caseId']] = $entry['stage'];
		}

		if (count($stages) > self::MAX_STAGES) {
			$stages = array_slice($stages, (count($stages) - self::MAX_STAGES), null, true);
		}

		return $stages;
	}//end withStage()
}//end class
