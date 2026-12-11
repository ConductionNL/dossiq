<?php

/**
 * An integriq channel id becomes a value the case's intakeChannel enum holds.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\ChannelIntake;
use PHPUnit\Framework\TestCase;

/**
 * Before this, the case save refused `teams` and every other channel id.
 */
class ChannelIntakeChannelValueTest extends TestCase
{
    /**
     * The enum the case schema declares (dossiq_register.json plus register.d).
     */
    private const ENUM = ['manual', 'balie', 'phone', 'email', 'post', 'website', 'forms', 'other', 'zgw-api'];

    /**
     * Each integriq channel id lands on a value of the enum.
     *
     * @return void
     */
    public function testEveryChannelIdLandsInTheEnum(): void
    {
        $expected = [
            'teams' => 'other',
            'messaging' => 'other',
            'public-space-report' => 'other',
            'office-document' => 'other',
            'form-submission' => 'forms',
            'mail' => 'email',
            'mail-1' => 'email',
            'email' => 'email',
            'phone' => 'phone',
            ' Website ' => 'website',
            '' => 'other',
        ];
        foreach ($expected as $channelId => $value) {
            $actual = ChannelIntake::intakeChannelOf(channelId: (string) $channelId);
            $this->assertSame($value, $actual, 'channel "'.$channelId.'"');
            $this->assertContains($actual, self::ENUM);
        }

    }//end testEveryChannelIdLandsInTheEnum()
}//end class
