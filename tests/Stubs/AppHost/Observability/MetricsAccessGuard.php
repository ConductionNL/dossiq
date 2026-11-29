<?php

/**
 * Test stub for OCA\\OpenRegister\\AppHost\\Observability\\MetricsAccessGuard.
 *
 * Decides who /api/metrics serves: an admin session, the app's scraper token
 * or an allowed address answers 200, everyone else 401 or 403. NOT scanned by PHPCS.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Stubs\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability;

use OCP\IRequest;

if (class_exists(MetricsAccessGuard::class) === false) {
	/**
	 * Decides who is served the metrics.
	 */
	class MetricsAccessGuard {
		/**
		 * The status this request gets.
		 *
		 * @param string   $appId   The adopting app.
		 * @param IRequest $request The request.
		 *
		 * @return int 200, 401 or 403.
		 */
		public function decide(string $appId, IRequest $request): int {
			return 403;
		}//end decide()
	}//end class
}//end if
