<?php

/**
 * Without OpenRegister's public page resolver a public page is a guest 404, never the app shell.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\PublicEntryPoints;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversTrait(\OCA\Dossiq\Controller\Support\PublicEntryPoints::class)]
class PublicEntryPointsTest extends TestCase {

	/**
	 * A controller over the given container; page() must never be reached on the 404 path.
	 *
	 * @param ContainerInterface|null $container The container, or null.
	 *
	 * @return object
	 */
	private static function controller(?ContainerInterface $container): object {
		return new class ($container) {
			use PublicEntryPoints;

			public string $appName = 'dossiq';

			public function __construct(public ?ContainerInterface $container) {
			}

			public function page(): Response {
				throw new \LogicException('the app shell must not be served without a resolver');
			}
		};
	}

	/**
	 * No container, or a container that cannot build the resolver: a guest 404.
	 *
	 * @return void
	 */
	public function testWithoutAResolverAPublicPageIsAGuest404(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('OpenRegister is not enabled'));

		foreach ([null, $container] as $candidate) {
			$response = self::controller($candidate)->publicPage('/aanvraag');

			$this->assertInstanceOf(TemplateResponse::class, $response);
			$this->assertSame('404', $response->getTemplateName());
			$this->assertSame('core', $response->getApp());
			$this->assertSame(TemplateResponse::RENDER_AS_GUEST, $response->getRenderAs());
		}
	}
}
