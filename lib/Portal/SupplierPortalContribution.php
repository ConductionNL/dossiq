<?php

/**
 * What a supplier sees and does in the portal: tenders, contracts, invoices, performance and messages.
 *
 * Split from PortalContributionProvider, which hands the `supplier` audience here.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

/**
 * The manifest of the `supplier` portal audience.
 *
 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
 */
final class SupplierPortalContribution {

	/**
	 * What a supplier may attach: what a resident may ({@see PortalConversation::ATTACHMENTS_FIELD}).
	 *
	 * @var array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/specs/supplier-portal/spec.md
	 */
	private const ATTACHMENTS_FIELD = PortalConversation::ATTACHMENTS_FIELD;

	/**
	 * The supplier's record collections, by id: each scoped by `supplierRef`
	 * and listable, in the order portaliq shows them.
	 *
	 * @var array<string, array{schema: string, label: string}>
	 */
	private const COLLECTIONS = [
		'tenders' => [
			'schema' => 'supplierTender',
			'label' => 'Aanbestedingen',
		],
		'contracts' => [
			'schema' => 'supplierContract',
			'label' => 'Contracten',
		],
		'invoices' => [
			'schema' => 'caseSupplierInvoice',
			'label' => 'Facturen',
		],
		// The supplier's own performance figures. `supplierKpi`
		// shipped with the portal's schema foundation and no
		// surface, so an instance computed a supplier's payment
		// record and showed it to nobody, least of all the
		// supplier it was about. Scoped by `supplierRef` like
		// every collection here, so a supplier reads their own
		// row and no one else's.
		'performance' => [
			'schema' => 'supplierKpi',
			'label' => 'Prestaties',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param PortalPages $pages Declares the pages of the collections and actions.
	 */
	public function __construct(
		private readonly PortalPages $pages,
	) {
	}//end __construct()

	/**
	 * Manifest for the `supplier` audience (unchanged from the v1 provider).
	 *
	 * The supplier's tenders, contracts, invoices, performance figures and
	 * message inbox, all scoped by the DEFAULT subjectRef == the record's
	 * `supplierRef`. Portaliq reads
	 * them RBAC-scoped to the subject; Dossiq exposes no portal endpoints of
	 * its own here.
	 *
	 * @return array<string, mixed> The supplier manifest.
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 */
	public function contribution(): array {
		$contribution = [
			'label' => PortalContributionProvider::SUPPLIER_GROUP,
			'collections' => $this->collections(),
			// An advisory body with a portal account answers its advice task (advice-onto-task 4.5b).
			'actions' => [$this->replyAction(), AdviceTaskAction::DEFINITION],
			'notifications' => ['tenderPublished', 'contractExpiring', 'invoiceDue'],
		];
		// A COMPANY THAT SIGNS IN WITH eHERKENNING GETS `supplier` from
		// portaliq's preset, and follows its own permit case there too. The
		// case collection is the resident's declaration, scoped by the same
		// `portalSubject`, so a company reads only what it filed itself
		// (portal-case-list-declarations D1).
		$contribution['collections'][] = (new CitizenManifest())->caseCollection();
		$contribution['pages'] = $this->pages->forCollections(
			collections: $contribution['collections'],
			actions: $contribution['actions'],
			group: PortalContributionProvider::SUPPLIER_GROUP
		);

		return $contribution;
	}//end contribution()

	/**
	 * The supplier's record collections, then its message inbox.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-09-09-move-portals-to-portaliq/tasks.md#T1
	 */
	private function collections(): array {
		$collections = [];
		foreach (self::COLLECTIONS as $id => $collection) {
			$collections[] = [
				'id' => $id,
				'register' => PortalContributionProvider::REGISTER,
				'schema' => $collection['schema'],
				'scopeField' => 'supplierRef',
				'label' => $collection['label'],
				'listable' => true,
			];
		}

		$collections[] = $this->inbox();

		return $collections;

	}//end collections()

	/**
	 * The supplier's message inbox, scoped by `supplierRef`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-req-portal-005-an-inbox-collection-must-name-the-fields-that-carry-its-message
	 */
	private function inbox(): array {
		return [
			'id' => 'messages',
			'kind' => 'inbox',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'supplierMessage',
			'scopeField' => 'supplierRef',
			'label' => 'Berichten',
			'listable' => true,
			// The inbox reads its own names (portaliq#702). Mark-read
			// writes the time to `readAt`'s field; without it a
			// supplier's message stayed unread forever.
			'messageFields' => [
				'receivedAt' => 'sentAt',
				'readAt' => 'readByRecipientAt',
				'attachments' => 'attachmentRefs',
			],
			// A supplier answers a message as a resident does in the berichtenbox.
			'reply' => [
				'action' => PortalContributionProvider::SUPPLIER_REPLY_ACTION,
				'subjectFrom' => 'subject',
			],
		];

	}//end inbox()

	/**
	 * The supplier's reply: a `supplierMessage` from the supplier to the buyer.
	 *
	 * Scoped by `supplierRef`, so portaliq stamps the signed-in supplier and
	 * no supplier writes as another. The `direction` is the server's, so a
	 * reply never arrives dressed as the buyer's message. `caseRef` is not
	 * whitelisted: no supplier collection can guard the case it names.
	 * `sentAt` is the server's moment of the reply (portaliq's
	 * `createdAtField`), so the buyer reads when the supplier wrote; the live
	 * pass of 29 Nov 2026 stored replies without it.
	 *
	 * @return array<string, mixed> The action.
	 *
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/specs/supplier-portal/spec.md
	 * @spec openspec/changes/archive/2026-11-29-supplier-portal-reads-its-collections/tasks.md#3
	 */
	private function replyAction(): array {
		return [
			'id' => PortalContributionProvider::SUPPLIER_REPLY_ACTION,
			'type' => 'create',
			'label' => 'Antwoorden',
			'register' => PortalContributionProvider::REGISTER,
			'schema' => 'supplierMessage',
			'scopeField' => 'supplierRef',
			'fields' => ['subject', 'body', 'attachmentRefs'],
			'defaults' => ['direction' => 'inbound'],
			'createdAtField' => 'sentAt',
			'requiredFields' => ['body'],
			'fieldConfigs' => [
				'subject' => ['label' => 'Onderwerp'],
				'body' => ['label' => 'Uw bericht', 'size' => 'large'],
				'attachmentRefs' => self::ATTACHMENTS_FIELD,
			],
		];

	}//end replyAction()
}//end class
