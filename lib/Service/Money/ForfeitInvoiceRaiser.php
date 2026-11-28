<?php

/**
 * Dossiq ForfeitInvoiceRaiser
 *
 * When an enforcement act is forfeited and its case type says a forfeit raises
 * an invoice, this asks the finance app for a payment request with an invoice
 * behind it: the forfeited amount, billed to the person on the case in the
 * configured payer role, linked to the case. Which role pays, which finance
 * administration bills and which kind of payment it is are case type
 * configuration; nothing here names a procedure.
 *
 * Nothing is raised without the setting, without a payer with an email
 * address, or without the finance app. A case that cannot be read or a request
 * the finance app refuses throws ForfeitInvoiceNotRaisedException; the caller
 * decides what that means for the act.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 *
 * @spec openspec/changes/archive/2026-11-28-case-money-is-configuration/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use OCA\Dossiq\Exception\ForfeitInvoiceNotRaisedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ForfeitInvoiceRaiserInterface;
use OCA\Dossiq\Service\People\PersonLinkReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Raises the invoice for a forfeited enforcement act.
 *
 * @spec openspec/changes/archive/2026-11-28-case-money-is-configuration/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
 */
class ForfeitInvoiceRaiser implements ForfeitInvoiceRaiserInterface {
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The register and schema settings, and the object service.
	 * @param PersonLinkReader $people The people on the case, to find who pays.
	 * @param CasePaymentReader $payments Hands out the finance app's payment leaf.
	 * @param LoggerInterface $logger Records why nothing was raised.
	 * @param IL10N $l10n Words the invoice line in the instance's language.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly PersonLinkReader $people,
		private readonly CasePaymentReader $payments,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Raise the invoice for a forfeited act, when its case type says so.
	 *
	 * @param array<string, mixed> $action The forfeited enforcement act.
	 *
	 * @return string|null The payment request id, or null when the case type does not ask
	 *                     for an invoice, nobody can be billed or there is no finance app.
	 *
	 * @throws ForfeitInvoiceNotRaisedException When the case cannot be read or the finance app refuses.
	 *
	 * @spec openspec/changes/archive/2026-11-28-case-money-is-configuration/specs/case-money-is-configuration/spec.md (REQ-DQM-005)
	 */
	public function raise(array $action): ?string {
		$run = $this->forfeitRun(action: $action);
		if (($run->caseType['forfeitRaisesInvoice'] ?? false) !== true) {
			return null;
		}

		$leaf = $this->readyLeaf(run: $run);
		if ($leaf === null) {
			return null;
		}

		return $this->requestInvoice(run: $run, leaf: $leaf);
	}//end raise()

	/**
	 * Read the payer into the run and the finance app's leaf; null, said in the log, when either is missing.
	 *
	 * @param ForfeitInvoiceRun $run The run.
	 *
	 * @return object|null The payment leaf, or null when no invoice can be asked for.
	 */
	private function readyLeaf(ForfeitInvoiceRun $run): ?object {
		$run->payer = $this->payerOn(caseId: $run->caseId, roleType: (string)($run->caseType['forfeitPayerRoleType'] ?? ''));
		$leaf = $this->payments->paymentLeaf();
		if ($run->payer === null || $leaf === null || method_exists($leaf, 'createAsApp') === false) {
			$this->logger->info('Dossiq: a forfeited penalty raised no invoice: no payer with an email address, or no finance app', ['case' => $run->caseId]);
			return null;
		}

		return $leaf;
	}//end readyLeaf()

	/**
	 * The act with its case and case type read.
	 *
	 * @param array<string, mixed> $action The forfeiting act.
	 *
	 * @return ForfeitInvoiceRun The run.
	 *
	 * @throws ForfeitInvoiceNotRaisedException When the store cannot be read.
	 */
	private function forfeitRun(array $action): ForfeitInvoiceRun {
		$run = new ForfeitInvoiceRun();
		$run->action = $action;
		$run->caseId = (string)($action['case'] ?? '');
		$run->openCase = $this->read(object: ['schemaKey' => 'case_schema', 'id' => $run->caseId], caseId: $run->caseId);
		$run->caseType = $this->read(
			object: ['schemaKey' => 'case_type_schema', 'id' => (string)($run->openCase['caseType'] ?? '')],
			caseId: $run->caseId
		);

		return $run;
	}//end forfeitRun()

	/**
	 * Ask the finance app for the invoice; refused when it refuses.
	 *
	 * @param ForfeitInvoiceRun $run  The run, with its payer.
	 * @param object            $leaf The finance app's payment leaf.
	 *
	 * @return string The payment request id, or ''.
	 *
	 * @throws ForfeitInvoiceNotRaisedException When the finance app refuses.
	 */
	private function requestInvoice(ForfeitInvoiceRun $run, object $leaf): string {
		try {
			$created = $leaf->createAsApp(
				AppIdentity::APP_ID,
				CasePaymentReader::CASE_REGISTER,
				CasePaymentReader::CASE_SCHEMA,
				$run->caseId,
				$this->invoiceOf(run: $run)
			);
		} catch (Throwable $e) {
			throw new ForfeitInvoiceNotRaisedException(reasonCode: ForfeitInvoiceNotRaisedException::FINANCE_REFUSED, caseId: $run->caseId, previous: $e);
		}

		return (string)($created['id'] ?? '');
	}//end requestInvoice()

	/**
	 * The invoice the finance app is asked for.
	 *
	 * @param ForfeitInvoiceRun $run The run, with its payer.
	 *
	 * @return array<string, mixed> The payment request.
	 */
	private function invoiceOf(ForfeitInvoiceRun $run): array {
		return [
			'requestType' => (string)($run->caseType['forfeitRequestType'] ?? 'dwangsom'),
			'amount' => (float)($run->action['penaltyPaymentAmount'] ?? 0),
			'currency' => 'EUR',
			'description' => trim($this->l10n->t('Forfeited penalty %s', [(string)($run->openCase['identifier'] ?? '')])),
			'debtor' => $run->payer,
			'invoiceRequested' => true,
			'administrationId' => (string)($run->caseType['forfeitAdministration'] ?? ''),
			'subjectType' => 'case',
		];
	}//end invoiceOf()

	/**
	 * The person on the case in the payer role, as a debtor, or null when nobody can be billed.
	 *
	 * @param string $caseId The case.
	 * @param string $roleType The role type that pays.
	 *
	 * @return array{name: string, email: string}|null The debtor.
	 */
	private function payerOn(string $caseId, string $roleType): ?array {
		if ($roleType === '') {
			return null;
		}

		foreach ($this->people->peopleOn(caseId: $caseId) as $link) {
			$email = $this->people->emailOf(link: $link);
			if ((string)($link['role'] ?? '') === $roleType && $email !== '') {
				return ['name' => $this->people->nameOf(link: $link), 'email' => $email];
			}
		}

		return null;
	}//end payerOn()

	/**
	 * One object by the schema a setting names, or [] when it is not configured or not held.
	 *
	 * @param array{schemaKey: string, id: string} $object The setting that names the schema, and the object id.
	 * @param string                               $caseId The case the read is for.
	 *
	 * @return array<string, mixed> The object.
	 *
	 * @throws ForfeitInvoiceNotRaisedException When the store cannot be read.
	 */
	private function read(array $object, string $caseId): array {
		$id = $object['id'];
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue($object['schemaKey']);
		if ($objectService === null || $id === '' || $schema === '') {
			return [];
		}

		try {
			return ($this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $id) ?? []);
		} catch (Throwable $e) {
			throw new ForfeitInvoiceNotRaisedException(reasonCode: ForfeitInvoiceNotRaisedException::STORE_UNREADABLE, caseId: $caseId, previous: $e);
		}
	}//end read()
}//end class
