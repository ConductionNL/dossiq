<?php

/**
 * The approval of an imported mandate decision, as the mandaat-matrix spec describes it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Mandaat\MandaatCsvParser;
use OCA\Dossiq\Service\Mandaat\MandaatRepository;
use OCA\Dossiq\Service\MandaatImportService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Approving a concept decision adopts it with all its mandates and lapses the prior one.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
#[CoversClass(MandaatImportService::class)]
#[CoversClass(MandaatRepository::class)]
#[UsesClass(MandaatCsvParser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaWriter::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class MandateApprovalScenarioTest extends TestCase
{

    private const HEADER = "mandaatNummer,omschrijving,rolNaam,plafondCents\n";

    private FakeTermijnStore $objects;

    private MandaatImportService $service;


    /**
     * A real repository and parser over an in-memory object store with two roles.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->objects = new FakeTermijnStore();
        $settings      = $this->createMock(SettingsService::class);
        $settings->method('getObjectService')->willReturn($this->objects);
        $settings->method('getConfigValue')->willReturnCallback(
            static function (string $key): string {
                return match ($key) {
                    'register' => 'dossiq',
                    'mandaterings_besluit_schema' => 'mandateDecision',
                    'mandaat_schema' => 'mandate',
                    'organisatie_rol_schema' => 'organisatieRol',
                    default => '',
                };
            },
        );
        $this->service = new MandaatImportService(
            repository: new MandaatRepository($settings, $this->createMock(LoggerInterface::class)),
            csvParser: new MandaatCsvParser(),
        );
        $this->objects->seed('organisatieRol', ['id' => 'rol-consulent', 'roleName' => 'Consulent']);
        $this->objects->seed('organisatieRol', ['id' => 'rol-manager', 'roleName' => 'Afdelingsmanager']);
    }//end setUp()


    /**
     * Scenario "Approval activates the new besluit and vervalt the prior": the new decision is
     * adopted, every one of its mandates becomes active, and the prior decision with the same
     * number lapses with an expiry date. A decision under another number is left alone.
     *
     * @return void
     *
     * @spec openspec/specs/mandaat-matrix/spec.md
     */
    public function testApprovalAdoptsTheNewDecisionWithEveryMandateAndLapsesThePrior(): void
    {
        $prior = $this->service->importFromCsv('CR-1', 'V1', 'uuid-1', self::HEADER."A-1,One,Consulent,100\n");
        $this->service->approveImport((string) $prior['mandateDecisionId']);

        $other = $this->service->importFromCsv('CR-2', 'Other', 'uuid-2', self::HEADER."B-1,Other,Consulent,100\n");
        $this->service->approveImport((string) $other['mandateDecisionId']);

        $new = $this->service->importFromCsv(
            'CR-1',
            'V2',
            'uuid-3',
            self::HEADER."A-1,One,Consulent,100\nA-2,Two,Afdelingsmanager,200\n"
        );
        $newId = (string) $new['mandateDecisionId'];

        $draftMandates = $this->mandatesOf(decisionId: $newId);
        self::assertCount(2, $draftMandates);
        foreach ($draftMandates as $mandate) {
            self::assertNotSame('active', ($mandate['status'] ?? null), 'a concept mandate is not active before approval');
        }

        $approved = $this->service->approveImport($newId);

        self::assertSame('determined', $approved['status']);
        self::assertSame('determined', $this->objects->store['mandateDecision'][$newId]['status']);
        foreach ($this->mandatesOf(decisionId: $newId) as $mandate) {
            self::assertSame('active', $mandate['status']);
        }

        $lapsed = $this->objects->store['mandateDecision'][$prior['mandateDecisionId']];
        self::assertSame('lapsed', $lapsed['status']);
        self::assertNotEmpty($lapsed['expiryDate'] ?? '');

        $untouched = $this->objects->store['mandateDecision'][$other['mandateDecisionId']];
        self::assertSame('determined', $untouched['status']);
        self::assertArrayNotHasKey('expiryDate', $untouched);
    }//end testApprovalAdoptsTheNewDecisionWithEveryMandateAndLapsesThePrior()


    /**
     * A decision that names its own in-force date expires the prior one the day before it.
     *
     * @return void
     */
    public function testThePriorDecisionExpiresTheDayBeforeTheNewOneTakesEffect(): void
    {
        $prior = $this->service->importFromCsv('CR-1', 'V1', 'uuid-1', self::HEADER."A-1,One,Consulent,100\n");
        $this->service->approveImport((string) $prior['mandateDecisionId']);

        $new   = $this->service->importFromCsv('CR-1', 'V2', 'uuid-2', self::HEADER."A-1,One,Consulent,100\n");
        $newId = (string) $new['mandateDecisionId'];
        $this->objects->store['mandateDecision'][$newId]['effectiveFrom'] = '2027-03-01';

        $this->service->approveImport($newId);

        $lapsed = $this->objects->store['mandateDecision'][$prior['mandateDecisionId']];
        self::assertSame('lapsed', $lapsed['status']);
        self::assertSame('2027-02-28', $lapsed['expiryDate']);
    }//end testThePriorDecisionExpiresTheDayBeforeTheNewOneTakesEffect()


    /**
     * A decision that names no in-force date expires the prior one on the day of approval.
     *
     * @return void
     */
    public function testWithoutAnEffectiveDateThePriorDecisionExpiresOnTheApprovalDay(): void
    {
        $prior = $this->service->importFromCsv('CR-1', 'V1', 'uuid-1', self::HEADER."A-1,One,Consulent,100\n");
        $this->service->approveImport((string) $prior['mandateDecisionId']);

        $new   = $this->service->importFromCsv('CR-1', 'V2', 'uuid-2', self::HEADER."A-1,One,Consulent,100\n");
        $newId = (string) $new['mandateDecisionId'];
        unset($this->objects->store['mandateDecision'][$newId]['effectiveFrom']);

        $approved = $this->service->approveImport($newId);

        $lapsed = $this->objects->store['mandateDecision'][$prior['mandateDecisionId']];
        self::assertSame(date('Y-m-d'), $lapsed['expiryDate']);
        self::assertSame($approved['effectiveFrom'], $lapsed['expiryDate']);
    }//end testWithoutAnEffectiveDateThePriorDecisionExpiresOnTheApprovalDay()


    /**
     * The stored mandates of one decision.
     *
     * @param string $decisionId The decision id.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mandatesOf(string $decisionId): array
    {
        return array_values(
            array_filter(
                $this->objects->store['mandate'],
                static fn (array $mandate): bool => ($mandate['mandateDecision'] ?? null) === $decisionId
            )
        );
    }//end mandatesOf()
}//end class
