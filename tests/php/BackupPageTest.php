<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\BackupPage;
use Studstash\I18n;
use Studstash\Mode;

final class BackupPageTest extends TestCase
{
    private function render(?Mode $mode, array $cookie = [], string $locale = 'en'): string
    {
        $this->file('sets/lego/1/set.txt', "name: A\n");
        $this->file('sets/lego/1/a.pdf', '%PDF');
        return BackupPage::render(new Backup($this->dir), new I18n($locale), $cookie, '9', $mode);
    }

    public function testSimpleModeOffersTheExportButNoRestore(): void
    {
        $html = $this->render(new Mode(''));
        $this->assertStringContainsString('<title>Backup and restore · Studstash</title>', $html);
        $this->assertStringContainsString('href="backup-download.php">Download backup</a>', $html);
        $this->assertStringContainsString('href="backup-download.php?media=1">Download backup with PDFs and pictures</a>', $html);
        $this->assertStringContainsString('The backup is about 8 B in 1 files; with PDFs and pictures about 4 B in 1 more files.', $html);
        $this->assertStringNotContainsString('id="restore-simple"', $html);
        $this->assertStringNotContainsString('id="restore-title"', $html);
        $this->assertStringNotContainsString('id="restore-form"', $html);
        $this->assertStringNotContainsString('type="file"', $html);
    }

    public function testAdvancedModeHasTheRestoreForm(): void
    {
        $html = $this->render(new Mode(''), [Mode::COOKIE => 'advanced']);
        $this->assertStringContainsString('id="restore-form"', $html);
        $this->assertStringContainsString('<input id="backup-file" class="backup-file" type="file" accept=".zip,application/zip">', $html);
        $this->assertStringNotContainsString('id="restore-simple"', $html);
        $this->assertStringContainsString('<script src="js/backup.js?v=9"></script>', $html);
        $this->assertStringContainsString('"backup.confirm_replace":"Replace %d files', $html);
        $this->assertStringContainsString('<a href="backup.php">Backup</a>', $html, 'the footer links to the page');
    }

    public function testTranslated(): void
    {
        $this->assertStringContainsString('Sicherung und Wiederherstellung', $this->render(new Mode(''), [], 'de'));
    }
}
