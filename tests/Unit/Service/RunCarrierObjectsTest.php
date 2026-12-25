<?php

/**
 * RunCarrierObjectsTest
 *
 * The subtree delete, files-widget upload target and shipped-template update
 * run carriers hand their constructor arguments to the services unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\FilesWidgetUploadTarget;
use OCA\LaunchPad\Service\InstalledShippedTemplate;
use OCA\LaunchPad\Service\ShippedTemplateUpdateRun;
use OCA\LaunchPad\Service\SubtreeDeletion;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the run carrier value objects.
 *
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Service\InstalledShippedTemplate
 */
#[CoversClass(\OCA\LaunchPad\Service\SubtreeDeletion::class)]
#[CoversClass(\OCA\LaunchPad\Service\FilesWidgetUploadTarget::class)]
#[CoversClass(\OCA\LaunchPad\Service\ShippedTemplateUpdateRun::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\InstalledShippedTemplate::class)]
final class RunCarrierObjectsTest extends TestCase
{
    public function testSubtreeDeletionKeepsRootAndDeletionTime(): void
    {
        $root = new Dashboard();
        $at = new DateTimeImmutable('2026-12-23T12:00:00+00:00');
        $deletion = new SubtreeDeletion($root, $at);
        self::assertSame($root, $deletion->root);
        self::assertSame($at, $deletion->deletedAt);
    }

    public function testUploadTargetKeepsFolderAndFilterAndDefaultsRootToNull(): void
    {
        $folder = $this->createMock(Folder::class);
        $target = new FilesWidgetUploadTarget($folder, ['image/png']);
        self::assertSame($folder, $target->folder);
        self::assertSame(['image/png'], $target->mimeFilter);
        self::assertNull($target->root);
    }

    public function testUploadTargetKeepsAnExplicitRoot(): void
    {
        $folder = $this->createMock(Folder::class);
        $root = $this->createMock(Folder::class);
        $target = new FilesWidgetUploadTarget($folder, [], $root);
        self::assertSame([], $target->mimeFilter);
        self::assertSame($root, $target->root);
    }

    public function testShippedTemplateUpdateRunKeepsIdAndInstalledTemplate(): void
    {
        $installed = new InstalledShippedTemplate(['id' => 'tpl'], new Dashboard());
        $run = new ShippedTemplateUpdateRun('tpl', $installed);
        self::assertSame('tpl', $run->templateId);
        self::assertSame($installed, $run->installed);
    }
}
