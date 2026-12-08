<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Backup;
use Studstash\Config;
use Studstash\I18n;
use Studstash\Log;
use Studstash\Mode;
use Studstash\Secrets;
use Studstash\SettingsApi;
use Studstash\SettingsPage;
use Studstash\ZipReader;

/** No secret value appears in a page, a response, the log or an export (#179). */
final class SecretsTest extends TestCase
{
    /** @return array<string, array<string, string>> built at run time: made-up values, no real secret */
    private static function values(): array
    {
        return [
            'rebrickable' => ['api_key' => implode('', ['RB', 'KEY', 'fake0001', 'abcd'])],
            'labeler' => ['token' => implode('', ['LBL', 'tok', 'fake0002', 'wxyz'])],
            'admin' => ['pin' => '90817263'],
            'integrations' => ['studbench_token' => implode('', ['STB', 'tok', 'fake0003', 'qrst'])],
        ];
    }

    public function testEverySecretLikeDefaultIsOnTheList(): void
    {
        foreach (Config::DEFAULTS as $section => $keys) {
            foreach (array_keys($keys) as $key) {
                $this->assertSame(
                    Secrets::looksSecret((string) $key),
                    Secrets::isSecret($section, (string) $key),
                    "$section.$key: a secret-like key must be in Secrets::KEYS (and only those)",
                );
            }
        }
        $this->assertSame(Secrets::KEYS, SettingsPage::SECRETS);
        $this->assertSame('wxyz', Secrets::tail('LBLtokensecret0002wxyz'));
        $this->assertSame('', Secrets::tail('abcd'));
    }

    public function testNoSecretValueInAnyPageResponseLogOrExport(): void
    {
        file_put_contents("{$this->dir}/config.json", json_encode(self::values()));
        $this->file('sets/lego/1/set.txt', "name: A\n");
        $config = Config::load(['STUDSTASH_DATA_DIR' => $this->dir]);
        $i18n = new I18n('en');
        $mode = Mode::fromConfig($config);
        $outputs = [];
        foreach ([[], [Mode::COOKIE => $mode->cookieValue()]] as $cookie) {
            $outputs[] = SettingsPage::render($config, $i18n, $cookie, '1', $mode);
        }
        $this->assertStringContainsString('ends in wxyz', $outputs[1], 'the last four characters are shown');
        $this->assertStringContainsString('ends in abcd', $outputs[1]);

        $log = new Log("{$this->dir}/log");
        $api = new SettingsApi($config, $mode, $log);
        $server = ['HTTP_X_STUDSTASH' => '1', 'HTTP_HOST' => 'studstash.local'];
        foreach (['rebrickable' => 'api_key', 'labeler' => 'token', 'integrations' => 'studbench_token'] as $section => $key) {
            $response = $api->handle('POST', 'set', ['section' => $section, 'key' => $key, 'value' => self::values()[$section][$key]], $server, [Mode::COOKIE => $mode->cookieValue()]);
            $outputs[] = (string) json_encode($response->data());
        }
        $outputs[] = (string) file_get_contents("{$this->dir}/log");

        (new Backup($this->dir))->export("{$this->dir}/out.zip", false);
        $zip = new ZipReader("{$this->dir}/out.zip");
        $outputs[] = (string) file_get_contents("{$this->dir}/out.zip");
        foreach ($zip->entries() as $entry) {
            $outputs[] = $zip->read($entry, 1 << 20);
        }

        foreach ($outputs as $i => $output) {
            foreach (self::values() as $keys) {
                foreach ($keys as $value) {
                    $this->assertStringNotContainsString($value, $output, "output $i must not hold a secret");
                }
            }
        }
    }
}
