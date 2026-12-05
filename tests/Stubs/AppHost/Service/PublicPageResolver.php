<?php

/**
 * Test stub for OCA\OpenRegister\AppHost\Service\PublicPageResolver.
 *
 * Mirrors the public signature of the real resolver; tests mock it. NOT scanned by PHPCS.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Stubs\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

if (class_exists(PublicPageResolver::class) === false) {
	/**
	 * Signature double; tests mock it.
	 */
	class PublicPageResolver {

		public const INITIAL_STATE_KEY = 'public_page';

		public const PUBLIC_MODE = 'public';

		public const PUBLIC_PREFIX = '/public/';

		public function __construct(
			private readonly PublicPageManifests $manifests,
			private readonly IUserSession $userSession,
			private readonly IURLGenerator $urlGenerator,
			private readonly IRequest $request,
		) {
		}

		public function isDeclared(string $appId, string $path): bool {
			return false;
		}

		public function respond(string $appId, string $path): ?Response {
			return null;
		}

		public function publicShell(string $appId): TemplateResponse {
			return new TemplateResponse($appId, 'index');
		}

		public static function declaredRoutes(array $manifest): array {
			return [];
		}
	}
}
