<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DashboardController;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCA\OpenRegister\AppHost\Service\PublicPageResolver;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The status page opens without a session; every other public path keeps the login.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
#[CoversClass(DashboardController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Controller\Support\SurfaceLoadEvents::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Settings\MenuLayout::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Settings\MenuOverlay::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Settings\MenuStructure::class)]
class DashboardControllerPublicPageTest extends TestCase {

	/**
	 * Initial state keys the controller provided.
	 *
	 * @var array<string, mixed>
	 */
	private array $provided = [];

	/**
	 * A resolver over a fixed list of declared paths.
	 *
	 * @param array<int, string> $declared Paths declared public.
	 * @param bool               $loggedIn Whether the visitor is signed in.
	 *
	 * @return PublicPageResolver
	 */
	private function resolver(array $declared, bool $loggedIn = false): PublicPageResolver {
		$resolver = $this->createMock(PublicPageResolver::class);
		$resolver->method('isDeclared')->willReturnCallback(fn (string $app, string $path): bool => in_array($path, $declared, true));
		$resolver->method('publicShell')->willReturnCallback(fn (string $app): TemplateResponse => new TemplateResponse($app, 'public-shell'));
		$resolver->method('respond')->willReturnCallback(
			function (string $app, string $path) use ($declared, $loggedIn) {
				if (in_array($path, $declared, true) === true) {
					return new TemplateResponse($app, 'public-shell');
				}

				return ($loggedIn === true) ? null : new RedirectResponse('/login');
			}
		);

		return $resolver;
	}//end resolver()

	/**
	 * A controller whose container answers the given resolver (null: none).
	 *
	 * @param PublicPageResolver|null $resolver The resolver.
	 * @param bool                    $withContainer Whether a container is injected at all.
	 *
	 * @return DashboardController
	 */
	private function controller(?PublicPageResolver $resolver, bool $withContainer = true): DashboardController {
		$state = $this->createMock(IInitialState::class);
		$state->method('provideInitialState')->willReturnCallback(function (string $key, mixed $value): void {
			$this->provided[$key] = $value;
		});

		$container = null;
		if ($withContainer === true) {
			$container = $this->createMock(ContainerInterface::class);
			if ($resolver === null) {
				$container->method('get')->willThrowException(new \RuntimeException('no such service'));
			} else {
				$container->method('get')->with(PublicPageResolver::class)->willReturn($resolver);
			}
		}

		return new DashboardController(
			request: $this->createMock(IRequest::class),
			initialState: $state,
			appConfig: $this->createMock(IAppConfig::class),
			surfaces: new SurfaceLoadEvents(eventDispatcher: $this->createMock(IEventDispatcher::class)),
			container: $container,
		);
	}//end controller()

	/**
	 * A declared status path gets the public shell and the public_page state.
	 *
	 * @return void
	 */
	public function testTheDeclaredStatusPageGetsThePublicShell(): void {
		$response = $this->controller($this->resolver(declared: ['/public/status/Ab12']))->publicPage('status/Ab12');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('public-shell', $response->getTemplateName());
		$this->assertTrue($this->provided['public_page'] ?? false);
	}//end testTheDeclaredStatusPageGetsThePublicShell()

	/**
	 * An undeclared path sends an anonymous visitor to the login.
	 *
	 * @return void
	 */
	public function testAnUndeclaredPathKeepsTheLogin(): void {
		$response = $this->controller($this->resolver(declared: ['/public/status/Ab12']))->publicPage('cases');

		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertArrayNotHasKey('public_page', $this->provided);
	}//end testAnUndeclaredPathKeepsTheLogin()

	/**
	 * A signed-in user on an undeclared path gets the ordinary app.
	 *
	 * @return void
	 */
	public function testASignedInUserGetsTheApp(): void {
		$response = $this->controller($this->resolver(declared: [], loggedIn: true))->publicPage('cases');

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('index', $response->getTemplateName());
	}//end testASignedInUserGetsTheApp()

	/**
	 * Without a resolver nothing is public.
	 *
	 * @return void
	 */
	public function testWithoutAResolverNothingIsPublic(): void {
		foreach ([$this->controller(null), $this->controller(null, withContainer: false)] as $controller) {
			$response = $controller->publicPage('status/Ab12');
			$this->assertInstanceOf(TemplateResponse::class, $response);
			$this->assertSame('404', $response->getTemplateName());
		}
	}//end testWithoutAResolverNothingIsPublic()

	/**
	 * The manifest declares the status page public, and only under /public/.
	 *
	 * @return void
	 */
	public function testTheManifestDeclaresOnlyTheStatusPagePublic(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$public   = [];
		foreach ($manifest['pages'] as $page) {
			if (($page['config']['mode'] ?? null) === 'public') {
				$public[] = $page['route'];
			}
		}

		$this->assertSame(['/public/status/:token'], $public);
	}//end testTheManifestDeclaresOnlyTheStatusPagePublic()
}//end class
