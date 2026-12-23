<?php

/**
 * Where the silence sweep stopped, so the next run continues there.
 *
 * The sweep reads its cases in batches under a budget, so one run never holds
 * cron for hours. A run that spends its budget leaves the case type and the
 * offset it reached; the next run starts from there instead of from the top,
 * and a full pass is not repeated within a day.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/case-status-machinery/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;

/**
 * The silence sweep's resume point, kept in app config.
 *
 * @spec openspec/specs/case-status-machinery/spec.md
 */
final class SilenceSweepCursor {

	/**
	 * App config key of the resume point, '' when no pass is under way.
	 *
	 * @var string
	 */
	public const KEY_CURSOR = 'autoclose_sweep_cursor';

	/**
	 * App config key of the moment the last full pass ended, as a unix time.
	 *
	 * @var string
	 */
	public const KEY_DONE_AT = 'autoclose_sweep_done_at';

	/**
	 * How long after a full pass the next one starts.
	 *
	 * @var int
	 */
	public const PASS_INTERVAL = 86400;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settings Where the resume point is kept.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
	) {
	}//end __construct()

	/**
	 * Where to start: the case type and offset a stopped pass reached, or the top.
	 *
	 * @return array{type: string, offset: int}
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function start(): array {
		$saved = json_decode($this->settings->getConfigValue(self::KEY_CURSOR), true);
		if (is_array($saved) === false) {
			return ['type' => '', 'offset' => 0];
		}

		return ['type' => (string)($saved['type'] ?? ''), 'offset' => max(0, (int)($saved['offset'] ?? 0))];
	}//end start()

	/**
	 * Whether a pass is due: one is under way, or the last full pass is a day old.
	 *
	 * @param int $now The current unix time.
	 *
	 * @return bool True when the sweep should read cases now.
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function due(int $now): bool {
		if ($this->start()['type'] !== '') {
			return true;
		}

		$doneAt = $this->settings->getConfigValue(self::KEY_DONE_AT);
		if ($doneAt === '') {
			return true;
		}

		return ($now - (int)$doneAt) >= self::PASS_INTERVAL;
	}//end due()

	/**
	 * Remember where a pass stopped on its budget.
	 *
	 * @param string $type   The case type being read.
	 * @param int    $offset How many of its open cases the next read skips.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function stopAt(string $type, int $offset): void {
		$this->settings->setConfigValue(self::KEY_CURSOR, (string)json_encode(['type' => $type, 'offset' => $offset]));
	}//end stopAt()

	/**
	 * Record a full pass, so the next one waits a day.
	 *
	 * @param int $now The current unix time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-status-machinery/spec.md
	 */
	public function finish(int $now): void {
		$this->settings->setConfigValue(self::KEY_CURSOR, '');
		$this->settings->setConfigValue(self::KEY_DONE_AT, (string)$now);
	}//end finish()
}//end class
