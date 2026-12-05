<?php

/**
 * Dossiq lifecycle registrar.
 *
 * Owns what this app hands to OpenRegister's lifecycle engine. Split out of
 * Application for the reason every registrar here is: the class references a
 * subsystem needs belong next to that subsystem, not on the bootstrap class.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterGrantsGatewayInterface;
use OCA\Dossiq\Kernel\Contracts\StatusTransitionServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Service\TermKind;
use OCP\IL10N;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Binds the lifecycle services OpenRegister resolves by name.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class LifecycleRegistrar {

	/**
	 * The term guard's tag, equal to TermNotExceededGuard::TAG.
	 *
	 * @var string
	 */
	public const TERM_GUARD_TAG = 'dossiq.termNotExceeded';

	/**
	 * Register the case lifecycle action provider.
	 *
	 * The `case` schema's `x-openregister-lifecycle.provider` names this FQCN,
	 * and OpenRegister's `LifecycleActionProviderRegistry` resolves it through
	 * the server container, which does reach this app's container. Autowiring
	 * alone would therefore probably work. It is stated anyway, for the same
	 * reason the `ObjectServiceInterface` alias in Application is: that
	 * registry is fail-closed, so a resolution that quietly failed would make
	 * the whole available-actions call answer 502, and a user would read that
	 * as a case whose timeline is dead rather than as a missing binding.
	 *
	 * {@see \OCA\Dossiq\Lifecycle\HoorzittingAfzienGuard} is named the same
	 * way, from a transition's `requires`, and is left to autowiring: it takes
	 * no constructor dependency. The term guard does take one, and a kind, so
	 * it is registered under its tags below.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerService(
			CaseActionProvider::class,
			static fn (ContainerInterface $container): CaseActionProvider => new CaseActionProvider(
				transitionEngine: $container->get(StatusTransitionServiceInterface::class),
				grants: $container->get(OpenRegisterGrantsGatewayInterface::class),
				// Claim it first: the moves of a case its reader does not handle.
				claim: $container->get(CaseClaimRule::class),
				// The acts a case offers, and what blocks them. Named here for
				// the reason the others are: this service is built by hand, so
				// a dependency added to the constructor and not to this call is
				// an ArgumentCountError on the available-actions call, which a
				// reader sees as a case whose timeline is dead. The four
				// collaborators it takes were the provider's own until the list
				// was split out; the list itself is autowired.
				actions: $container->get(CaseActionList::class),
				logger: $container->get(LoggerInterface::class),
			)
		);

		$this->registerTermGuards(context: $context);
	}//end register()

	/**
	 * Register the term guard once per term kind, under the tag a transition's `requires` names.
	 *
	 * OpenRegister's `requires` is one tag without arguments, so the kind is
	 * part of the tag: `dossiq.termNotExceeded` reads the statutory term,
	 * `dossiq.termNotExceeded.<kind>` the term of that kind.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/one-term-capability/specs/termijn-binding/spec.md#requirement-a-transition-can-refuse-once-a-term-ran-out-req-term-one-03
	 */
	private function registerTermGuards(IRegistrationContext $context): void {
		// The tag is spelled here, not read as TermNotExceededGuard::TAG: reading
		// the constant autoloads the guard, which implements an OpenRegister
		// interface, and dossiq registers before OpenRegister's autoloader exists.
		// That aborted dossiq's whole register() (5 Dec 2026, Nextcloud 34: no
		// listeners, no flow nodes, no service aliases). Kept equal by a test.
		$tags = [self::TERM_GUARD_TAG => TermKind::STATUTORY];
		foreach (TermKind::ALL as $kind) {
			$tags[self::TERM_GUARD_TAG.'.'.$kind] = $kind;
		}

		foreach ($tags as $tag => $kind) {
			$context->registerService(
				$tag,
				static fn (ContainerInterface $container): TermNotExceededGuard => new TermNotExceededGuard(
					terms: $container->get(TermServiceInterface::class),
					l10n: $container->get(IL10N::class),
					kind: $kind,
				)
			);
		}
	}//end registerTermGuards()
}//end class
