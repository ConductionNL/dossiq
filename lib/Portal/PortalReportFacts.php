<?php

/**
 * Dossiq portal report facts.
 *
 * What the reporter of a report filed without an account sees about the case
 * on the portal thread (a-report-without-an-account-is-a-case-type T02). The
 * case type declares the fields in portalReportDeclaration.reporterFields:
 * `status` is the public step the case sits in, the same name a resident
 * reads on the case page, and `deadline` the day the case is due. Nothing
 * else of the case is answered, and no case is answered for a report that
 * opened none.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Intake\PortalReportCase;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The case fields a report's case type declares its reporter sees.
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportFacts {
	use SearchesObjects;

	/**
	 * The declaration key listing the fields.
	 */
	public const FIELDS = 'reporterFields';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Resolves the register, the schemas and the object service.
	 * @param IL10N                    $l10n            The labels.
	 * @param LoggerInterface          $logger          Records a read that failed.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The facts the reporter of this report sees, or [] when the report
	 * opened no case or its case type declares no field.
	 *
	 * @param string $reportId The report portaliq stored.
	 *
	 * @return array<int, array{key: string, label: string, value: string, kind: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function forReport(string $reportId): array {
		$objects  = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		if (trim($reportId) === '' || $objects === null || $register === '') {
			return [];
		}

		try {
			return (array)$this->runAsSystemIfAvailable(
				objectService: $objects,
				operation: fn (): array => $this->read(objects: $objects, ask: ['register' => $register, 'reportId' => trim($reportId)])
			);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: the facts of a report could not be read', ['report' => $reportId, 'error' => $e->getMessage()]);
			return [];
		}
	}//end forReport()

	/**
	 * Read the case of the report and its case type, and answer the declared fields.
	 *
	 * @param object $objects  The OpenRegister ObjectService.
	 * @param array{register: string, reportId: string} $ask The dossiq register and the report.
	 *
	 * @return array<int, array{key: string, label: string, value: string, kind: string}>
	 */
	private function read(object $objects, array $ask): array {
		$case = $this->reportCase(objects: $objects, ask: $ask);
		$caseTypeId = trim((string)($case['caseType'] ?? ''));
		if ($case === null || $caseTypeId === '') {
			return [];
		}

		$caseType = $this->findObjectAsArrayUnscoped(
			objectService: $objects,
			register: $ask['register'],
			schema: (string)$this->settingsService->getConfigValue('case_type_schema'),
			id: $caseTypeId
		);

		return $this->factsOf(objects: $objects, parts: ['register' => $ask['register'], 'case' => $case, 'caseType' => $caseType]);
	}//end read()

	/**
	 * The case the report opened, or null when there is none.
	 *
	 * @param object                                    $objects The OpenRegister ObjectService.
	 * @param array{register: string, reportId: string} $ask     The dossiq register and the report.
	 *
	 * @return array<string, mixed>|null
	 */
	private function reportCase(object $objects, array $ask): ?array {
		$cases = $this->searchObjectsAsArraysUnscoped(
			objectService: $objects,
			register: $ask['register'],
			schema: (string)$this->settingsService->getConfigValue('case_schema'),
			filters: [PortalReportCase::REPORT_REF => $ask['reportId'], '_limit' => 1]
		);
		$case = ($cases[0] ?? null);
		if (is_array($case) === false || (string)($case[PortalReportCase::REPORT_REF] ?? '') !== $ask['reportId']) {
			return null;
		}

		return $case;
	}//end reportCase()

	/**
	 * The facts the case type declares, read off the case.
	 *
	 * @param object                                                                                  $objects The OpenRegister ObjectService.
	 * @param array{register: string, case: array<string, mixed>, caseType: array<string, mixed>|null} $parts   The register, the case and its case type.
	 *
	 * @return array<int, array{key: string, label: string, value: string, kind: string}>
	 */
	private function factsOf(object $objects, array $parts): array {
		$facts = [];
		foreach ($this->declaredFields(caseType: $parts['caseType']) as $field) {
			$fact = $this->fact(field: $field, case: $parts['case'], objects: $objects, register: $parts['register']);
			if ($fact !== null) {
				$facts[] = $fact;
			}
		}

		return $facts;
	}//end factsOf()

	/**
	 * The fields the case type declares, in its order, each once.
	 *
	 * @param array<string, mixed>|null $caseType The case type.
	 *
	 * @return array<int, string>
	 */
	private function declaredFields(?array $caseType): array {
		$fields = ($caseType[PortalReportCase::DECLARATION][self::FIELDS] ?? null);
		if (is_array($fields) === false) {
			return [];
		}

		return array_values(array_unique(array_filter($fields, static fn (mixed $field): bool => is_string($field) === true)));
	}//end declaredFields()

	/**
	 * One fact, or null when the case holds no value for the field or the field is unknown.
	 *
	 * @param string               $field    The declared field.
	 * @param array<string, mixed> $case     The case.
	 * @param object               $objects  The OpenRegister ObjectService.
	 * @param string               $register The dossiq register.
	 *
	 * @return array{key: string, label: string, value: string, kind: string}|null
	 */
	private function fact(string $field, array $case, object $objects, string $register): ?array {
		$fact = null;
		if ($field === 'status') {
			$value = $this->currentStep(case: $case, objects: $objects, register: $register);
			$fact  = ['key' => 'status', 'label' => $this->l10n->t('Status'), 'value' => $value, 'kind' => 'status'];
		}

		if ($field === 'deadline') {
			$value = substr(trim((string)($case['deadline'] ?? '')), 0, 10);
			$fact  = ['key' => 'deadline', 'label' => $this->l10n->t('Due by'), 'value' => $value, 'kind' => 'date'];
		}

		if ($fact === null || $fact['value'] === '') {
			return null;
		}

		return $fact;
	}//end fact()

	/**
	 * The public step the case sits in, as a resident reads it on the case page; '' when none.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param object               $objects  The OpenRegister ObjectService.
	 * @param string               $register The dossiq register.
	 *
	 * @return string
	 */
	private function currentStep(array $case, object $objects, string $register): string {
		$statusTypes = $this->searchObjectsAsArraysUnscoped(
			objectService: $objects,
			register: $register,
			schema: (string)$this->settingsService->getConfigValue('status_type_schema'),
			filters: ['caseType' => (string)($case['caseType'] ?? ''), '_limit' => 100]
		);

		foreach ((new CaseSteps())->forCase(case: $case, statusTypes: $statusTypes) as $step) {
			if (($step['state'] ?? '') === CaseSteps::CURRENT) {
				return (string)($step['label'] ?? '');
			}
		}

		return '';
	}//end currentStep()
}//end class
