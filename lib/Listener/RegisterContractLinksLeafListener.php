<?php

/**
 * Dossiq RegisterContractLinksLeafListener.
 *
 * The server half of the case page's contract-links leaf: the "Open in Jira"
 * and "Open in GitHub" rows of the Linked card. The JS half registers the
 * same id in `src/integrations/contractLinks.js`, and
 * `scripts/check-integration-parity.sh` (hydra gate 24) correlates the two.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Service\Integration\LeafAvailability;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafIdentity;
use OCA\OpenRegister\Service\Integration\LeafRendering;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Contributes the `dossiq-contract-links` render leaf to OpenRegister's catalogue.
 *
 * Render only: the leaf reads integriq's contract links from the client, so it
 * passes no provider. It is available only where integriq is installed.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
 */
class RegisterContractLinksLeafListener implements IEventListener {

	/**
	 * The shared leaf id, equal to `CONTRACT_LINKS_LEAF` in the JS half.
	 *
	 * @var string
	 */
	public const LEAF_ID = 'dossiq-contract-links';

	/**
	 * Constructor.
	 *
	 * @param IL10N           $l10n   Localisation for the label.
	 * @param LoggerInterface $logger Logger: a failing listener costs only its own leaf.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Contribute the leaf descriptor.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterLeafProvidersEvent === false) {
			return;
		}

		try {
			$event->registerLeaf($this->descriptor(), null);
		} catch (Throwable $e) {
			// Never take the leaf catalogue down: log and skip this leaf only.
			$this->logger->warning(
				'Dossiq could not register the ' . self::LEAF_ID . ' leaf: ' . $e->getMessage(),
				['exception' => $e]
			);
		}
	}//end handle()

	/**
	 * Build the leaf descriptor, written out so the parity check can read it.
	 *
	 * @return LeafDescriptor The descriptor.
	 *
	 * @spec openspec/changes/case-contract-link/specs/case-contract-link/spec.md#requirement-a-case-page-links-to-where-the-case-lives-outside
	 */
	private function descriptor(): LeafDescriptor {
		return new LeafDescriptor(
			identity: new LeafIdentity(
				id: 'dossiq-contract-links',
				label: $this->l10n->t('Outside links'),
				icon: 'OpenInNew',
				group: 'external',
			),
			kinds: [LeafDescriptor::KIND_RENDER_SURFACE],
			availability: new LeafAvailability(requiredApp: 'integriq'),
			rendering: $this->rendering(),
		);
	}//end descriptor()

	/**
	 * How the leaf renders: a mount hand-off on the case's detail page.
	 *
	 * @return LeafRendering The rendering.
	 */
	private function rendering(): LeafRendering {
		return new LeafRendering(
			surfaces: ['detail-page'],
			renderMode: LeafDescriptor::RENDER_MODE_MOUNT,
		);
	}//end rendering()
}//end class
