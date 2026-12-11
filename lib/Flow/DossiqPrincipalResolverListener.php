<?php

/**
 * Dossiq DossiqPrincipalResolverListener
 *
 * Hands OpenRegister's flow engine the principal type dossiq owns: `role`, an
 * organisation role whose group answers a step (flow-typed-principals 8.1).
 * Registered by name on `RegisterPrincipalResolversEvent`, so an instance
 * without OpenRegister still boots and simply offers no `role` type.
 *
 * @category Flow
 * @package  OCA\Dossiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 *
 * @template-implements IEventListener<Event>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers the organisation-role resolver with the engine.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 *
 * @template-implements IEventListener<Event>
 */
class DossiqPrincipalResolverListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param OrganisationRolePrincipalResolver $resolver The `role` resolver.
	 * @param LoggerInterface                   $logger   Says why the type was not offered.
	 */
	public function __construct(
		private readonly OrganisationRolePrincipalResolver $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Register the resolver when the engine asks for them.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof RegisterPrincipalResolversEvent) === false) {
			return;
		}

		try {
			$event->registerResolver(resolver: $this->resolver);
		} catch (Throwable $e) {
			// Another app already claims `role`: the engine refuses the second
			// claim, and this instance keeps the first rather than failing boot.
			$this->logger->warning(
				'Dossiq: the role principal type was not offered to the flow engine',
				['error' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
