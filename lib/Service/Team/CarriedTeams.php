<?php

/**
 * The reader's teams as GET /api/me/team last answered them, kept for the page to carry.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Team
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Team;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * A per-user cache of the `/api/me/team` answer.
 *
 * Reading the teams means an OpenRegister search over the organisation roles.
 * The page must not wait on that while it renders, so the page carries only
 * what the endpoint answered before; on a miss the frontend asks the endpoint.
 *
 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
 */
class CarriedTeams {

	/**
	 * How long an answer may be carried, in seconds.
	 */
	public const TTL = 600;

	/**
	 * The cache, or null when the instance has none.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Build the cache.
	 *
	 * @param ICacheFactory $cacheFactory Creates the distributed cache.
	 */
	public function __construct(ICacheFactory $cacheFactory) {
		if ($cacheFactory->isAvailable() === true) {
			$this->cache = $cacheFactory->createDistributed('dossiq-me-team');
		}
	}//end __construct()

	/**
	 * Keep the answer the endpoint gave this user.
	 *
	 * @param string $userId The user.
	 * @param array  $answer The `/api/me/team` answer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
	 */
	public function remember(string $userId, array $answer): void {
		$this->cache?->set($userId, $answer, self::TTL);
	}//end remember()

	/**
	 * The answer kept for this user, or null when there is none.
	 *
	 * @param string $userId The user.
	 *
	 * @return array|null The `/api/me/team` answer.
	 *
	 * @spec openspec/changes/page-renders-without-openregister-reads/specs/my-team/spec.md#requirement-the-page-carries-the-teams-without-reading-openregister
	 */
	public function recalled(string $userId): ?array {
		$answer = $this->cache?->get($userId);
		if (is_array($answer) === false) {
			return null;
		}

		return $answer;
	}//end recalled()
}//end class
