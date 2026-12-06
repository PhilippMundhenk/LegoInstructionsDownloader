<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;

final class ConfigTest extends TestCase
{
    public function testDataDirComesFromTheNewThenTheOldVariable(): void
    {
        $this->assertSame('/a', Config::dataDir(['STUDSTASH_DATA_DIR' => '/a/', 'DOWNLOADS_DIR' => '/b']));
        $this->assertSame('/b', Config::dataDir(['STUDSTASH_DATA_DIR' => ' ', 'DOWNLOADS_DIR' => '/b']));
        $this->assertSame('/downloads', Config::dataDir([]));
    }

    public function testFirstStartWritesEveryKeyWithItsDefault(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertNull($config->error);
        $this->assertSame($this->dir, $config->dataDir);
        $written = json_decode((string) file_get_contents("{$this->dir}/config.json"), true);
        $this->assertSame(Config::DEFAULTS, $written);
        $this->assertSame('de-de', $config->legoLocale());
        $this->assertSame('https://www.lego.com', $config->legoBaseUrl());
        $this->assertSame(30, $config->httpTimeout());
        $this->assertSame('/var/log/studstash.log', $config->logFile());
        $this->assertSame('/downloads', $config->publicPrefix());
    }

    public function testFileValuesWinOverDefaultsAndMissingKeysAreAdded(): void
    {
        $this->file('config.json', json_encode(['lego' => ['locale' => 'en-gb'], 'extra' => ['keep' => true], 'http' => 'broken']));
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertSame('en-gb', $config->legoLocale());
        $written = json_decode((string) file_get_contents("{$this->dir}/config.json"), true);
        $this->assertSame('en-gb', $written['lego']['locale']);
        $this->assertSame('https://www.lego.com', $written['lego']['base_url']);
        $this->assertSame(['keep' => true], $written['extra']);
        $this->assertSame(['timeout' => 30, 'delay_ms' => 1000], $written['http']);
    }

    public function testSourcesAreSwitchedInTheFileOrTheEnvironment(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertTrue($config->get('sources', 'archive_org'));
        $this->assertFalse($config->get('sources', 'brickinstructions'), 'the scan archive is opt-in');
        $this->assertSame('https://archive.org', $config->baseUrl('sources', 'archive_org_base_url'));
        $this->assertSame('https://lego.brickinstructions.com', $config->baseUrl('sources', 'brickinstructions_base_url'));
        $this->assertSame(1000, $config->httpDelayMs());
        $this->assertTrue($config->set('sources', 'brickinstructions', true));
        $this->assertTrue(Config::load(['STUDSTASH_DATA_DIR' => $this->dir])->get('sources', 'brickinstructions'));

        $env = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_SOURCES_BRICKINSTRUCTIONS' => 'no', 'STUDSTASH_HTTP_DELAY_MS' => '-5', 'STUDSTASH_SOURCES_ARCHIVE_ORG_BASE_URL' => 'file:///x']);
        $this->assertFalse($env->get('sources', 'brickinstructions'));
        $this->assertSame(0, $env->httpDelayMs(), 'never negative');
        $this->assertSame('https://archive.org', $env->baseUrl('sources', 'archive_org_base_url'), 'only http and https');
    }

    public function testUploadLimitInBytes(): void
    {
        $this->assertSame(100 * 1048576, Config::load(['STUDSTASH_DATA_DIR' => $this->dir])->uploadMaxBytes());
        $this->assertSame(5 * 1048576, Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_UPLOADS_MAX_MB' => '5'])->uploadMaxBytes());
        $this->assertSame(1048576, Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_UPLOADS_MAX_MB' => '-3'])->uploadMaxBytes(), 'at least 1 MB');
    }

    public function testBackfillDefaults(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertSame([true, 2000, 30], [$config->get('backfill', 'enabled'), $config->get('backfill', 'delay_ms'), $config->get('backfill', 'retry_days')]);
        $off = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_BACKFILL_ENABLED' => '0']);
        $this->assertFalse($off->get('backfill', 'enabled'));
    }

    public function testCompleteFileIsNotRewritten(): void
    {
        Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        touch("{$this->dir}/config.json", 1000000000);
        clearstatcache();
        Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        clearstatcache();
        $this->assertSame(1000000000, filemtime("{$this->dir}/config.json"));
    }

    public function testValuesOfTheWrongTypeFallBackToTheDefault(): void
    {
        $this->file('config.json', json_encode(['http' => ['timeout' => 'soon'], 'lego' => ['locale' => 'nonsense', 'base_url' => 'ftp://x']]));
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertSame(30, $config->httpTimeout());
        $this->assertSame('de-de', $config->legoLocale());
        $this->assertSame('https://www.lego.com', $config->legoBaseUrl());
    }

    public function testEnvironmentOverridesSingleKeysWithoutWritingThem(): void
    {
        $config = Config::load([
            'STUDSTASH_DATA_DIR' => $this->dir,
            'STUDSTASH_LEGO_LOCALE' => 'FR-FR',
            'STUDSTASH_LEGO_BASE_URL' => 'http://127.0.0.1:9/',
            'STUDSTASH_HTTP_TIMEOUT' => '0',
            'STUDSTASH_WEB_PUBLIC_PREFIX' => '/files/',
        ]);
        $this->assertSame('fr-fr', $config->legoLocale());
        $this->assertSame('http://127.0.0.1:9', $config->legoBaseUrl());
        $this->assertSame(30, $config->httpTimeout());
        $this->assertSame('/files', $config->publicPrefix());
        $this->assertTrue($config->overridden('lego', 'locale'));
        $this->assertFalse($config->overridden('log', 'file'));
        $this->assertStringContainsString('"de-de"', (string) file_get_contents("{$this->dir}/config.json"));
    }

    public function testOldVariableNamesAreFallbacks(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'LEGO_LOCALE' => 'en-us', 'LEGO_LOG_FILE' => '/tmp/x.log']);
        $this->assertSame('en-us', $config->legoLocale());
        $this->assertSame('/tmp/x.log', $config->logFile());
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'LEGO_LOCALE' => 'en-us', 'STUDSTASH_LEGO_LOCALE' => 'es-es']);
        $this->assertSame('es-es', $config->legoLocale());
    }

    public function testSetWritesBackAndRefusesOverriddenUnknownAndWrongTypes(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir, 'STUDSTASH_HTTP_TIMEOUT' => '5']);
        $this->assertTrue($config->set('lego', 'locale', 'en-gb'));
        $this->assertSame('en-gb', json_decode((string) file_get_contents("{$this->dir}/config.json"), true)['lego']['locale']);
        $this->assertFalse($config->set('http', 'timeout', 9));
        $this->assertSame(5, $config->httpTimeout());
        $this->assertFalse($config->set('lego', 'nope', 'x'));
        $this->assertFalse($config->set('lego', 'locale', 3));
    }

    public function testBooleanOverridesAreCast(): void
    {
        $method = new \ReflectionMethod(Config::class, 'cast');
        $this->assertTrue($method->invoke(null, 'yes', false));
        $this->assertFalse($method->invoke(null, 'off', true));
        $this->assertSame(7, $method->invoke(null, '7', 1));
        $this->assertSame('x', $method->invoke(null, 'x', 'y'));
    }

    public function testBrokenFileIsKeptAndReported(): void
    {
        $this->file('config.json', '{broken');
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $this->assertStringContainsString('does not parse', (string) $config->error);
        $this->assertSame('{broken', file_get_contents("{$this->dir}/config.json"));
        $this->assertSame('de-de', $config->legoLocale());
    }

    public function testMissingDataFolderUsesDefaults(): void
    {
        $config = Config::load(['STUDSTASH_DATA_DIR' => "{$this->dir}/missing"]);
        $this->assertSame('de-de', $config->legoLocale());
        $this->assertFileDoesNotExist("{$this->dir}/missing/config.json");
    }

    public function testUnknownKeyIsAnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Config::load(['STUDSTASH_DATA_DIR' => $this->dir])->get('lego', 'colour');
    }

    public function testProcessEnvironmentIsTheDefault(): void
    {
        putenv('STUDSTASH_DATA_DIR=' . $this->dir);
        try {
            $this->assertSame($this->dir, Config::load()->dataDir);
        } finally {
            putenv('STUDSTASH_DATA_DIR');
        }
    }
}
