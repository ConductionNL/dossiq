<?php

/**
 * Binding an integration seam to a real adapter, or saying that it is not one.
 *
 * Two seams in dossiq render or send through an adapter that dossiq itself
 * cannot ship: the Berichtenbox transport and the beschikking template engine.
 * Both are per-customer contracts, and both belong in integriq or filinq rather
 * than here (ADR-041, and the `dossiq-delivers-nothing` ruling).
 *
 * 🔴 THE DEFECT THIS EXISTS TO FIX IS NOT THE MISSING TRANSPORT. It is that
 * the mock said nothing. `BerichtenboxService::getAdapter()` constructed
 * `MockAdapter` inline with the comment "For MVP, always use mock adapter":
 * no DI registration and no config switch, so an integrator could not
 * substitute a real adapter without editing dossiq, and everything around the
 * mock was real. A compose dialog, a routing service, a read-status job and
 * four Awb templates all worked, a send returned a message id, and nothing
 * reached Mijn Overheid. That reads as a working channel and is not one.
 *
 * So the seam does two things now. It resolves whatever class the admin named,
 * which is the substitution point. And when nothing is named it falls back to
 * the mock LOUDLY: a translated warning in the log, and a Simulated row on the
 * Integrations page, which is the half a reader actually sees.
 *
 * The shape is the one the signing seam had before signing moved to filinq:
 * probe, use the real thing when it is there, fall back with a translated
 * warning when it is not.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Service\Registrar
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
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registrar;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves an adapter named in app config, or the mock, saying which.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
final class ConfiguredAdapter {

	/**
	 * The adapter this instance actually has for one seam.
	 *
	 * @param ContainerInterface   $container The DI container.
	 * @param array<string, mixed> $seam      The seam: `configKey` (app-config key naming the adapter class),
	 *                                        `interface` (which a named class must implement), `mockClass` (the
	 *                                        built-in mock, used when nothing else answers), `fallbackReason`
	 *                                        (translated sentence saying why the mock is running) and, optionally,
	 *                                        `defaultClass` (what an empty key binds instead of the mock when the
	 *                                        seam has a real default on this instance; null keeps the mock) and
	 *                                        `chosenMockReason` (translated sentence logged when the key names the
	 *                                        mock itself; null logs nothing for that choice) and `simulated`
	 *                                        (`class`, a second class that only simulates the seam, and `reason`,
	 *                                        the translated sentence logged when the key names it; null for none).
	 *
	 * @return object The adapter. Never null: a seam with no adapter would fail
	 *                at the call site, where the caller can do nothing about it.
	 *
	 * @template T of object
	 *
	 * @psalm-param array{
	 *     configKey: string,
	 *     interface: class-string<T>,
	 *     mockClass: class-string<T>,
	 *     fallbackReason: string,
	 *     defaultClass?: class-string<T>|null,
	 *     chosenMockReason?: string|null,
	 *     simulated?: array{class: string, reason: string}|null
	 * } $seam
	 * @psalm-return T
	 *
	 * @phpstan-param array{
	 *     configKey: string,
	 *     interface: class-string<T>,
	 *     mockClass: class-string<T>,
	 *     fallbackReason: string,
	 *     defaultClass?: class-string<T>|null,
	 *     chosenMockReason?: string|null,
	 *     simulated?: array{class: string, reason: string}|null
	 * } $seam
	 * @phpstan-return T
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function resolve(ContainerInterface $container, array $seam): object {
		$configKey = $seam['configKey'];
		$mockClass = $seam['mockClass'];
		$logger = $container->get(LoggerInterface::class);
		$named = $this->named(container: $container, configKey: $configKey, mockClass: $mockClass, defaultClass: ($seam['defaultClass'] ?? null));
		$binding = new AdapterBinding(container: $container, logger: $logger, configKey: $configKey, named: $named);
		$mock = ['class' => $mockClass, 'fallbackReason' => $seam['fallbackReason'], 'chosenMockReason' => ($seam['chosenMockReason'] ?? null)];
		if ($this->mockIsAsked(binding: $binding, mock: $mock) === true || $this->isUnusable(binding: $binding, interface: $seam['interface']) === true) {
			return $container->get($mockClass);
		}

		$adapter = $this->buildNamed(binding: $binding, mockClass: $mockClass);
		$this->warnWhenSimulated(binding: $binding, simulated: ($seam['simulated'] ?? null));

		return $adapter;
	}//end resolve()

	/**
	 * Log a warning when the key names the class that only simulates the seam.
	 *
	 * @param AdapterBinding                            $binding   The container, logger, config key and the class the key names.
	 * @param array{class: string, reason: string}|null $simulated The simulating class and the translated sentence to log, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function warnWhenSimulated(AdapterBinding $binding, ?array $simulated): void {
		if ($simulated !== null && $binding->named === $simulated['class']) {
			$binding->logger->warning($simulated['reason'], ['app' => AppIdentity::APP_ID, 'configKey' => $binding->configKey]);
		}
	}//end warnWhenSimulated()

	/**
	 * Whether the key names no adapter, or names the mock itself; logged when so.
	 *
	 * @param AdapterBinding       $binding The container, logger, config key and the class the key names.
	 * @param array<string, mixed> $mock    The built-in mock as `class`, the translated sentences for an empty key
	 *                                      as `fallbackReason` and for a chosen mock as `chosenMockReason` (or null).
	 *
	 * @return bool True when the mock runs.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function mockIsAsked(AdapterBinding $binding, array $mock): bool {
		if ($binding->named === '') {
			$binding->logger->warning($mock['fallbackReason'], ['app' => AppIdentity::APP_ID, 'configKey' => $binding->configKey]);

			return true;
		}

		if ($binding->named === $mock['class'] && $mock['chosenMockReason'] !== null) {
			$binding->logger->warning($mock['chosenMockReason'], ['app' => AppIdentity::APP_ID, 'configKey' => $binding->configKey]);

			return true;
		}

		return false;
	}//end mockIsAsked()

	/**
	 * Whether the named class is missing or does not implement the seam, logged when so.
	 *
	 * A NAMED CLASS THAT DOES NOT ANSWER IS AN ERROR, NOT A FALLBACK. The
	 * admin asked for a real adapter; quietly running the mock instead
	 * would put the page back to claiming a channel it does not have. The
	 * mock still runs, because refusing to boot the app over one config
	 * value helps nobody, but the log says plainly what happened.
	 *
	 * @param AdapterBinding $binding The container, logger, config key and the class the key names.
	 * @param string $interface The seam the adapter implements.
	 *
	 * @return bool True when the mock has to run instead.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function isUnusable(AdapterBinding $binding, string $interface): bool {
		$named = $binding->named;
		if (class_exists($named) === false || is_a($named, $interface, true) === false) {
			$binding->logger->error(
				$binding->container->get(IL10N::class)->t(
					'The adapter class named in %1$s cannot be used: %2$s is missing or does not '
					. 'implement the seam. A mock adapter is running in its place.',
					[$binding->configKey, $named]
				),
				['app' => AppIdentity::APP_ID]
			);

			return true;
		}

		return false;
	}//end isUnusable()

	/**
	 * Build the named adapter, or the mock when building it fails.
	 *
	 * @param AdapterBinding $binding The container, logger, config key and the class the key names.
	 * @param string $mockClass The built-in mock.
	 *
	 * @return mixed The adapter.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	private function buildNamed(AdapterBinding $binding, string $mockClass): mixed {
		$container = $binding->container;
		$configKey = $binding->configKey;
		try {
			return $container->get($binding->named);
		} catch (Throwable $e) {
			$binding->logger->error(
				$container->get(IL10N::class)->t(
					'The adapter class named in %1$s could not be built. A mock adapter is running '
					. 'in its place.',
					[$configKey]
				),
				['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);

			return $container->get($mockClass);
		}
	}//end buildNamed()

	/**
	 * The class the key names, or the seam's real default for an empty key.
	 *
	 * AN EMPTY KEY BINDS THE REAL DEFAULT WHEN THE INSTANCE HAS ONE, AND SAYS
	 * NOTHING. The seam decides it at resolve time rather than writing the
	 * key, because a written key outlives the app it names.
	 *
	 * @param ContainerInterface $container    The DI container.
	 * @param string             $configKey    App-config key naming the adapter class.
	 * @param string             $mockClass    The built-in mock.
	 * @param string|null        $defaultClass The real default, or null.
	 *
	 * @return string The class to bind, or '' for the mock with its warning.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function named(ContainerInterface $container, string $configKey, string $mockClass, ?string $defaultClass): string {
		$named = trim($container->get(IAppConfig::class)->getValueString(AppIdentity::APP_ID, $configKey, ''));
		if ($named === '' && $defaultClass !== null && $defaultClass !== $mockClass) {
			return $defaultClass;
		}

		return $named;
	}//end named()
}//end class
