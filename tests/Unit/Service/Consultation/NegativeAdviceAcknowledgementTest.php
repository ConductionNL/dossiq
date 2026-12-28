<?php

/**
 * Unit tests for NegativeAdviceAcknowledgement and AdviceObligationSettlement.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\Consultation\AdviceObligationSettlement;
use OCA\Dossiq\Service\Consultation\ConsultationDependencyGraph;
use OCA\Dossiq\Service\Consultation\ConsultationRecords;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\Consultation\ConsultationStatusRules;
use OCA\Dossiq\Service\Consultation\NegativeAdviceAcknowledgement;
use OCA\Dossiq\Service\Obligations\ObligationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Taking note of a negative advice, and what it settles.
 */
#[CoversClass(NegativeAdviceAcknowledgement::class)]
#[CoversClass(AdviceObligationSettlement::class)]
#[UsesClass(ConsultationRecords::class)]
#[UsesClass(ConsultationStatusRules::class)]
final class NegativeAdviceAcknowledgementTest extends TestCase {

	/**
	 * The consultation reads.
	 *
	 * @var ConsultationService&MockObject
	 */
	private ConsultationService&MockObject $consultations;

	/**
	 * The settings (and through them the object service).
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService&MockObject $settings;

	/**
	 * The obligations.
	 *
	 * @var ObligationService&MockObject
	 */
	private ObligationService&MockObject $obligations;

	/**
	 * The unit under test.
	 *
	 * @var NegativeAdviceAcknowledgement
	 */
	private NegativeAdviceAcknowledgement $acknowledgement;

	/**
	 * Wire the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->consultations = $this->createMock(ConsultationService::class);
		$this->settings      = $this->createMock(SettingsService::class);
		$this->obligations   = $this->createMock(ObligationService::class);
		$dates               = $this->createMock(CaseDateNormaliser::class);
		$dates->method('nowAsMoment')->willReturn('2026-12-28T09:00:00+00:00');
		$rules = new ConsultationStatusRules();

		$this->acknowledgement = new NegativeAdviceAcknowledgement(
			settingsService: $this->settings,
			logger: $this->createMock(LoggerInterface::class),
			consultations: $this->consultations,
			rules: $rules,
			records: new ConsultationRecords(
                repository: $this->createMock(ConsultationRepository::class),
                dependencyGraph: $this->createMock(ConsultationDependencyGraph::class),
                obligations: $this->obligations,
            ),
			dates: $dates,
		);
	}//end setUp()

	/**
	 * A request that does not exist is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownRequestIsRefused(): void {
		$this->consultations->method('getConsultation')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Consultation not found');

		$this->acknowledgement->acknowledge(consultationId: 'gone', userId: 'anna');
	}//end testAnUnknownRequestIsRefused()

	/**
	 * A request with a positive advice, or one already acknowledged, has nothing to take note of.
	 *
	 * @return void
	 */
	public function testARequestWithoutAWaitingNegativeAdviceIsRefused(): void {
		$this->consultations->method('getConsultation')->willReturnOnConsecutiveCalls(
			['id' => 'c1', 'advice' => 'positive', 'status' => 'advice_given'],
			['id' => 'c2', 'advice' => 'negative', 'status' => 'advice_given', 'negativeAdviceAcknowledgedAt' => '2026-12-28T08:00:00+00:00'],
		);

		foreach (['c1', 'c2'] as $id) {
			try {
				$this->acknowledgement->acknowledge(consultationId: $id, userId: 'anna');
				self::fail('Expected a refusal for ' . $id);
			} catch (RuntimeException $e) {
				self::assertSame('No negative advice awaits acknowledgement', $e->getMessage());
			}
		}
	}//end testARequestWithoutAWaitingNegativeAdviceIsRefused()

	/**
	 * Taking note stamps who and when on the request and meets the obligation it kept open.
	 *
	 * @return void
	 */
	public function testAcknowledgingStampsTheRequestAndMeetsTheObligation(): void {
		$stored = ['id' => 'c1', 'advice' => 'negative', 'status' => 'advice_given'];
		$this->consultations->method('getConsultation')->willReturn($stored);
		$objectService = new class($stored) {

			/**
			 * The rows written, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $writes = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $stored The stored row.
			 */
			public function __construct(private readonly array $stored) {
			}

			/**
			 * The stored row.
			 *
			 * @param string                 $id      The object id.
			 * @param ObjectFindOptions|null $options Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				return $this->stored;
			}

			/**
			 * Record a patch.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->writes[] = $patch->data;
				return ['id' => $patch->objectId] + $patch->data;
			}

			/**
			 * Record a whole save.
			 *
			 * @param array<string, mixed> $object  The data.
			 * @param ObjectSaveOptions    $options The target and uuid.
			 * @param bool                 $_rbac   Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true): array {
				$this->writes[] = $object;
				return $object;
			}
		};
		$this->settings->method('getObjectService')->willReturn($objectService);
		$this->settings->method('getConfigValue')->willReturn('some-id');
		$this->obligations->method('idForSource')->with(source: 'c1')->willReturn('ob-1');
		$this->obligations->expects(self::once())->method('meet')
			->with(obligationId: 'ob-1', note: 'The advice request reached advice_given.');

		$result = $this->acknowledgement->acknowledge(consultationId: 'c1', userId: 'anna');

		self::assertSame(
			['id' => 'c1', 'negativeAdviceAcknowledgedBy' => 'anna', 'negativeAdviceAcknowledgedAt' => '2026-12-28T09:00:00+00:00'],
			$result
		);
		self::assertCount(1, $objectService->writes);
		self::assertSame('anna', $objectService->writes[0]['negativeAdviceAcknowledgedBy']);
	}//end testAcknowledgingStampsTheRequestAndMeetsTheObligation()

	/**
	 * Only a negative advice no case worker has taken note of is listed as pending on a case.
	 *
	 * @return void
	 */
	public function testPendingListsOnlyUnacknowledgedNegativeAdvice(): void {
		$this->consultations->method('getConsultationsForCase')->with(caseId: 'zaak-uuid')->willReturn(
			[
				['id' => 'c1', 'advice' => 'negative', 'status' => 'advice_given', 'adviceAuthority' => 'Brandweer'],
				['id' => 'c2', 'advice' => 'negative', 'status' => 'advice_given', 'adviceAuthority' => 'Welstand', 'negativeAdviceAcknowledgedAt' => '2026-12-28T09:00:00+00:00'],
				['id' => 'c3', 'advice' => 'positive', 'status' => 'advice_given', 'adviceAuthority' => 'Milieu'],
				['id' => 'c4', 'advice' => 'negative', 'status' => 'withdrawn', 'adviceAuthority' => 'Politie'],
			]
		);

		self::assertSame([['id' => 'c1', 'adviceAuthority' => 'Brandweer']], $this->acknowledgement->pending(caseId: 'zaak-uuid'));
	}//end testPendingListsOnlyUnacknowledgedNegativeAdvice()

	/**
	 * A withdrawal withdraws the obligation and a still-blocking row leaves it alone.
	 *
	 * @return void
	 */
	public function testSettlementWithdrawsOrLeavesTheObligation(): void {
		$rules      = new ConsultationStatusRules();
		$settlement = new AdviceObligationSettlement(obligations: $this->obligations, rules: $rules);
		$this->obligations->method('idForSource')->willReturn('ob-1');
		$this->obligations->expects(self::once())->method('withdraw')
			->with(obligationId: 'ob-1', reason: 'The advice request was withdrawn.');
		$this->obligations->expects(self::never())->method('meet');

		$settlement->settle(consultationId: 'c1', newStatus: 'withdrawn');
		$settlement->settle(consultationId: 'c1', newStatus: 'received');
	}//end testSettlementWithdrawsOrLeavesTheObligation()
}//end class
