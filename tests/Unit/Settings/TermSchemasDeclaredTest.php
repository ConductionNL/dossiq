<?php

/**
 * The term schemas expose the properties and states the termijnbewaking-schemas spec documents.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Reads the merged register (dossiq_register.json plus register.d) as OpenRegister imports it.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 */
class TermSchemasDeclaredTest extends TestCase
{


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


    /**
     * Scenario "Schemas materialise with documented properties": a term instance requires its
     * case, start and both end dates and a status, and the status has the six documented states.
     *
     * @return void
     *
     * @spec openspec/specs/termijnbewaking-schemas/spec.md
     */
    public function testATermInstanceRequiresItsDatesAndHasTheSixStates(): void
    {
        $instance = $this->schemas()['deadlineInstance'];

        foreach (['case', 'startDate', 'endDateCalculated', 'endDateCurrent', 'status'] as $property) {
            self::assertContains($property, $instance['required'], $property.' is required');
            self::assertArrayHasKey($property, $instance['properties']);
        }

        self::assertArrayHasKey('deadlineDefinition', $instance['properties'], 'the instance names its definition');
        self::assertSame(
            ['lopend', 'paused', 'verlengd', 'completed', 'exceeded', 'withdrawn'],
            $instance['properties']['status']['enum']
        );
    }//end testATermInstanceRequiresItsDatesAndHasTheSixStates()


    /**
     * Scenario "Schemas materialise with documented properties": a term event requires its
     * instance, moment and type, and its type covers every documented event.
     *
     * @return void
     *
     * @spec openspec/specs/termijnbewaking-schemas/spec.md
     */
    public function testATermEventTypeCoversEveryDocumentedEvent(): void
    {
        $event = $this->schemas()['termijnGebeurtenis'];

        foreach (['deadlineInstance', 'moment', 'type'] as $property) {
            self::assertContains($property, $event['required'], $property.' is required');
        }

        foreach (['start', 'pause', 'hervat', 'verleng', 'voltooi', 'exceeded', 'ingebrekestelling-received', 'penaltypayment-gestart'] as $type) {
            self::assertContains($type, $event['properties']['type']['enum'], $type.' is an event type');
        }
    }//end testATermEventTypeCoversEveryDocumentedEvent()
}//end class
