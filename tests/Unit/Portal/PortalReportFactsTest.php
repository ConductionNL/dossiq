<?php

/**
 * Portal report facts test
 *
 * The reporter of a report filed without an account sees on the portal thread
 * only the case fields its case type declares (reporterFields), and nothing
 * for a report that opened no case.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\PortalCaseReaders;
use OCA\Dossiq\Portal\PortalContributionProvider;
use OCA\Dossiq\Portal\PortalReportFacts;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Dossiq\Portal\PortalReportFacts::class)]
#[UsesClass(\OCA\Dossiq\Portal\CaseSteps::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\StatusPublicLabels::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\DeclaredRows::class)]
#[UsesClass(\OCA\Dossiq\Portal\OverviewWords::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalCaseReaders::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalPages::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalStarts::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentDocumentsPage::class)]
#[UsesClass(\OCA\Dossiq\Portal\ResidentPortal::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PageStartAction::class)]
class PortalReportFactsTest extends TestCase {
	private const REPORT = 'report-1';

	/**
	 * The service over a register holding one case for the report, of a case
	 * type that declares `$fields`.
	 *
	 * @param array<int, string>|null $fields The declared reporterFields, or null for none.
	 * @param string                  $status The case's status.
	 *
	 * @return PortalReportFacts
	 */
	private function service(?array $fields, string $status = 's2'): PortalReportFacts {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());
		$objects->method('searchObjectsBySlug')->willReturnCallback(static function (...$args) use ($status): array {
			$query = json_encode($args);
			if (str_contains((string)$query, 'statusType') === true) {
				return [
					['id' => 's1', 'order' => 1, 'name' => 'Ontvangen', 'publicLabel' => 'Ontvangen'],
					['id' => 's2', 'order' => 2, 'name' => 'In behandeling', 'publicLabel' => 'In behandeling'],
				];
			}

			if (str_contains((string)$query, self::REPORT) === false) {
				return [];
			}

			return [['id' => 'case-1', 'caseType' => 'ct-1', 'status' => $status, 'deadline' => '2026-12-30', 'title' => 'Melding', 'portalReportRef' => self::REPORT]];
		});
		$objects->method('find')->willReturnCallback(function ($id, ?ObjectFindOptions $options = null) use ($fields) {
			if ($id !== 'ct-1') {
				return null;
			}

			$declaration = ['custodianGroup' => 'vertrouwenspersonen'];
			if ($fields !== null) {
				$declaration['reporterFields'] = $fields;
			}

			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('jsonSerialize')->willReturn(['id' => 'ct-1', 'portalReportDeclaration' => $declaration]);
			return $entity;
		});

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => [
			'register' => 'dossiq',
			'case_schema' => 'case',
			'case_type_schema' => 'caseType',
			'status_type_schema' => 'statusType',
		][$key] ?? '');

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new PortalReportFacts($settings, $l10n, new NullLogger());
	}//end service()

	/**
	 * A declared status reads as the public step the case sits in, a declared deadline as its day.
	 *
	 * @return void
	 */
	public function testTheDeclaredFieldsAreAnsweredInTheirOrder(): void {
		$this->assertSame(
			[
				['key' => 'status', 'label' => 'Status', 'value' => 'In behandeling', 'kind' => 'status'],
				['key' => 'deadline', 'label' => 'Due by', 'value' => '2026-12-30', 'kind' => 'date'],
			],
			$this->service(['status', 'deadline', 'status', 'title'])->forReport(self::REPORT)
		);
	}//end testTheDeclaredFieldsAreAnsweredInTheirOrder()

	/**
	 * A case on no known step has no status to show, so only its deadline is answered.
	 *
	 * @return void
	 */
	public function testACaseOnNoKnownStepAnswersNoStatus(): void {
		$this->assertSame(
			[['key' => 'deadline', 'label' => 'Due by', 'value' => '2026-12-30', 'kind' => 'date']],
			$this->service(['status', 'deadline'], 'gone')->forReport(self::REPORT)
		);
	}//end testACaseOnNoKnownStepAnswersNoStatus()

	/**
	 * Nothing is answered when the case type declares no field, or the report opened no case.
	 *
	 * @return void
	 */
	public function testNothingIsAnsweredUndeclaredOrWithoutACase(): void {
		$this->assertSame([], $this->service(null)->forReport(self::REPORT));
		$this->assertSame([], $this->service([])->forReport(self::REPORT));
		$this->assertSame([], $this->service(['status'])->forReport('another-report'));
		$this->assertSame([], $this->service(['status'])->forReport(''));
	}//end testNothingIsAnsweredUndeclaredOrWithoutACase()

	/**
	 * The citizen contribution names the method portaliq calls, and it answers through the reader.
	 *
	 * @return void
	 */
	public function testTheContributionNamesTheMethodPortaliqCalls(): void {
		$provider = new PortalContributionProvider(readers: new PortalCaseReaders(reportFacts: $this->service(['status'])));

		$this->assertSame('reportThreadFacts', $provider->getContribution(['audience' => 'client'])['reportThreadFacts'] ?? null);
		$this->assertSame('In behandeling', $provider->reportThreadFacts(self::REPORT)[0]['value']);
		$this->assertSame([], (new PortalContributionProvider())->reportThreadFacts(self::REPORT));
	}//end testTheContributionNamesTheMethodPortaliqCalls()
}//end class
