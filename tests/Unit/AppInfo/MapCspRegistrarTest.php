<?php

/**
 * The map hosts dossiq allows: the base-map tiles and the PDOK map layers
 * the location dialog draws over them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\AppInfo\Registrar\MapCspRegistrar;
use OCA\Dossiq\Service\Map\MapLayerHosts;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The image hosts of the map policy.
 */
class MapCspRegistrarTest extends TestCase {
	/**
	 * The base-map tile hosts and PDOK may load their images on a page.
	 *
	 * @return void
	 */
	public function testPdokMapLayersMayLoadTheirImages(): void {
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willThrowException(new \RuntimeException('no layer hosts'));

		$imageSources = $this->directive(policy: $this->policyAddedOnAPage(server: $server)->buildPolicy(), directive: 'img-src');

		$this->assertContains(needle: 'https://service.pdok.nl', haystack: $imageSources);
		$this->assertContains(needle: 'https://*.tile.openstreetmap.org', haystack: $imageSources);
	}//end testPdokMapLayersMayLoadTheirImages()

	/**
	 * The hosts of configured map layers may load their images too.
	 *
	 * @return void
	 */
	public function testConfiguredLayerHostsMayLoadTheirImages(): void {
		$hosts = $this->createMock(originalClassName: MapLayerHosts::class);
		$hosts->method('hosts')->willReturn(['https://gis.example.nl', 'https://services.arcgis.com']);
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->with(MapLayerHosts::class)->willReturn($hosts);

		$imageSources = $this->directive(policy: $this->policyAddedOnAPage(server: $server)->buildPolicy(), directive: 'img-src');

		$this->assertContains(needle: 'https://gis.example.nl', haystack: $imageSources);
		$this->assertContains(needle: 'https://services.arcgis.com', haystack: $imageSources);
		$this->assertContains(needle: 'https://service.pdok.nl', haystack: $imageSources);
	}//end testConfiguredLayerHostsMayLoadTheirImages()

	/**
	 * Unreadable layer hosts leave the base policy in place.
	 *
	 * @return void
	 */
	public function testUnreadableLayerHostsLeaveTheBasePolicy(): void {
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willThrowException(new \RuntimeException('no config'));

		$imageSources = $this->directive(policy: $this->policyAddedOnAPage(server: $server)->buildPolicy(), directive: 'img-src');

		$this->assertContains(needle: 'https://service.pdok.nl', haystack: $imageSources);
		$this->assertNotContains(needle: 'https://gis.example.nl', haystack: $imageSources);
	}//end testUnreadableLayerHostsLeaveTheBasePolicy()

	/**
	 * Registering only subscribes: nothing is read until a page builds its policy.
	 *
	 * @return void
	 */
	public function testRegisteringReadsNothing(): void {
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->expects($this->never())->method('get');
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('addListener')
			->with(AddContentSecurityPolicyEvent::class, $this->isType('callable'));

		(new MapCspRegistrar())->register(dispatcher: $dispatcher, server: $server);
	}//end testRegisteringReadsNothing()

	/**
	 * A policy that cannot be added does not fail the page.
	 *
	 * @return void
	 */
	public function testAFailingPolicyAddDoesNotFailThePage(): void {
		$server = $this->createMock(originalClassName: ContainerInterface::class);
		$server->method('get')->willThrowException(new \RuntimeException('no layer hosts'));
		$event = $this->createMock(originalClassName: AddContentSecurityPolicyEvent::class);
		$event->expects($this->once())->method('addPolicy')->willThrowException(new \RuntimeException('no CSP manager'));

		$this->listenerFor(server: $server)($event);
	}//end testAFailingPolicyAddDoesNotFailThePage()

	/**
	 * The listener the registrar subscribes.
	 *
	 * @param ContainerInterface $server The server container.
	 *
	 * @return callable
	 */
	private function listenerFor(ContainerInterface $server): callable {
		$listener   = null;
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('addListener')->willReturnCallback(
			static function (string $event, callable $added) use (&$listener): void {
				$listener = $added;
			}
		);

		(new MapCspRegistrar())->register(dispatcher: $dispatcher, server: $server);
		$this->assertIsCallable(actual: $listener);

		return $listener;
	}//end listenerFor()

	/**
	 * Fire the page-policy event and return the policy the registrar added.
	 *
	 * @param ContainerInterface $server The server container.
	 *
	 * @return ContentSecurityPolicy
	 */
	private function policyAddedOnAPage(ContainerInterface $server): ContentSecurityPolicy {
		$policy = null;
		$event  = $this->createMock(originalClassName: AddContentSecurityPolicyEvent::class);
		$event->method('addPolicy')->willReturnCallback(
			static function (ContentSecurityPolicy $added) use (&$policy): void {
				$policy = $added;
			}
		);

		$this->listenerFor(server: $server)($event);
		$this->assertInstanceOf(expected: ContentSecurityPolicy::class, actual: $policy);

		return $policy;
	}//end policyAddedOnAPage()

	/**
	 * The sources of one directive in a built policy string.
	 *
	 * @param string $policy    The built policy.
	 * @param string $directive The directive name.
	 *
	 * @return list<string>
	 */
	private function directive(string $policy, string $directive): array {
		foreach (explode(separator: ';', string: $policy) as $part) {
			$words = explode(separator: ' ', string: trim(string: $part));
			if ($words[0] === $directive) {
				return array_slice(array: $words, offset: 1);
			}
		}

		return [];
	}//end directive()
}//end class
