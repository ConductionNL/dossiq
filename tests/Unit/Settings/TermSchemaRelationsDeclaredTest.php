<?php

/**
 * The term schemas point at each other along the chain the termijnbewaking-schemas spec documents.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Reads the merged register (dossiq_register.json plus register.d) as OpenRegister imports it.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermSchemaRelationsDeclaredTest extends TestCase
{
    /**
     * Scenario "Relations between schemas are declared": a term instance names its definition, and
     * its events, notice of default, calculation and payout each name the record they hang from.
     *
     * @return void
     *
     * @spec openspec/specs/termijnbewaking-schemas/spec.md
     */
    public function testEachTermSchemaNamesTheRecordItHangsFrom(): void
    {
        $schemas = $this->schemas();

        $chain = [
            'deadlineInstance'          => 'deadlineDefinition',
            'termijnGebeurtenis'        => 'deadlineInstance',
            'noticeOfDefault'           => 'deadlineInstance',
            'penaltyPaymentCalculation' => 'noticeOfDefault',
            'dwangsomUitbetaling'       => 'penaltyPaymentCalculation',
        ];

        foreach ($chain as $schema => $parentProperty) {
            self::assertArrayHasKey(key: $schema, array: $schemas);
            $property = $schemas[$schema]['properties'][$parentProperty] ?? null;
            self::assertIsArray(actual: $property, message: $schema.' names '.$parentProperty);
            self::assertSame(expected: 'string', actual: $property['type'], message: $schema.'.'.$parentProperty);
        }

        self::assertArrayHasKey(key: 'deadlineDefinition', array: $schemas);
        self::assertArrayHasKey(key: 'deadlineInstance', array: $schemas['termijnGebeurtenis']['properties']);
        self::assertArrayHasKey(key: 'deadlineInstance', array: $schemas['noticeOfDefault']['properties']);
    }//end testEachTermSchemaNamesTheRecordItHangsFrom()

    /**
     * The merged register's schemas.
     *
     * @return array<string, array<string, mixed>>
     */
    private function schemas(): array
    {
        $settings = __DIR__.'/../../../lib/Settings';
        [$merged] = (new RegisterFragmentMerger())->merge(
            base: json_decode((string) file_get_contents($settings.'/dossiq_register.json'), true),
            fragmentDir: $settings.'/register.d'
        );

        return $merged['components']['schemas'];
    }//end schemas()
}//end class
