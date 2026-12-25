<?php

/**
 * ShippedTemplateTextsTest
 *
 * Unit tests for ShippedTemplateTexts: merging a template's translation files into its widget texts.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\ShippedTemplateTexts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @uses \OCA\LaunchPad\Support\WidgetTexts
 * @uses \OCA\LaunchPad\Service\DemoSeedLanguages
 * @uses \OCA\LaunchPad\Service\DemoSeedTranslation
 */
#[CoversClass(\OCA\LaunchPad\Service\ShippedTemplateTexts::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedLanguages::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedTranslation::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class ShippedTemplateTextsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/launchpad-texts-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir);
    }

    private function definition(): array
    {
        return [
            'templateId' => 'intranet',
            'language'   => 'en',
            'dashboard'  => ['widgets' => [['widgetId' => 'tile', 'tileTitle' => 'Welcome', 'content' => []], 'skip-me']],
        ];
    }

    public function testADefinitionWithoutATemplateIdOrTranslationFilesIsReturnedUnchanged(): void
    {
        $texts = new ShippedTemplateTexts();

        $this->assertSame($this->definition(), $texts->withLanguages(definition: $this->definition(), dir: $this->dir));

        $noId = ['dashboard' => ['widgets' => []]];
        $this->assertSame($noId, $texts->withLanguages(definition: $noId, dir: $this->dir));
    }

    public function testATranslationFileTurnsTheTitleIntoALanguageMap(): void
    {
        file_put_contents(
            $this->dir . '/intranet.nl.json',
            json_encode(['language' => 'nl', 'strings' => ['Welcome' => 'Welkom', 'Empty' => '', 5 => 'ignored']])
        );

        $result = (new ShippedTemplateTexts())->withLanguages(definition: $this->definition(), dir: $this->dir);

        $this->assertSame(['en' => 'Welcome', 'nl' => 'Welkom'], $result['dashboard']['widgets'][0]['tileTitle']);
        $this->assertSame('skip-me', $result['dashboard']['widgets'][1]);
    }

    public function testAFileWithoutALanguageOrStringsIsIgnored(): void
    {
        file_put_contents($this->dir . '/intranet.xx.json', json_encode(['strings' => ['Welcome' => 'x']]));
        file_put_contents($this->dir . '/intranet.de.json', json_encode(['language' => 'de']));

        $result = (new ShippedTemplateTexts())->withLanguages(definition: $this->definition(), dir: $this->dir);

        $this->assertSame($this->definition(), $result);
    }
}
