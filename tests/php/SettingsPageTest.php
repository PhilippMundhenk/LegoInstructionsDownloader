<?php

declare(strict_types=1);

namespace Studstash\Tests;

use Studstash\Config;
use Studstash\I18n;
use Studstash\Mode;
use Studstash\SettingsPage;

final class SettingsPageTest extends TestCase
{
    private function render(array $cookie, array $env = [], string $locale = 'en'): string
    {
        $config = Config::load($env + ['STUDSTASH_DATA_DIR' => $this->dir]);
        return SettingsPage::render($config, new I18n($locale), $cookie, '3', Mode::fromConfig($config));
    }

    public function testAdvanced(): void
    {
        $html = $this->render([Mode::COOKIE => 'advanced'], ['STUDSTASH_HTTP_TIMEOUT' => '5']);
        $this->assertStringContainsString('<title>Settings · Studstash</title>', $html);
        $this->assertStringContainsString('id="setting-sources-brickinstructions" type="checkbox" data-section="sources" data-key="brickinstructions">', $html);
        $this->assertStringContainsString('id="setting-http-delay_ms" type="number" min="0" step="1" value="1000" data-section="http" data-key="delay_ms">', $html);
        $this->assertStringContainsString('value="5" data-section="http" data-key="timeout" readonly>', $html, 'set by the environment');
        $this->assertStringContainsString('<span class="setting-badge">environment</span>', $html);
        $this->assertStringContainsString('data-key="file" readonly>', $html, 'container setup');
        $this->assertStringContainsString('<span class="setting-badge">container setup</span>', $html);
        $this->assertStringContainsString('Off by default: the site has no terms of use', $html);
        $this->assertStringNotContainsString('data-key="pin"', $html);
        $this->assertStringContainsString('No PIN is set', $html);
        $this->assertStringContainsString('<form id="pin-change"', $html);
        $this->assertStringNotContainsString('id="pin-current"', $html);
        $this->assertStringContainsString('<a class="menu-link" href="settings.php">Settings</a>', $html);
        $this->assertStringContainsString('<script src="js/settings.js?v=3"></script>', $html);
    }

    public function testSimpleModeAndPins(): void
    {
        $simple = $this->render([]);
        $this->assertStringContainsString('The settings can be changed in advanced mode.', $simple);
        $this->assertStringNotContainsString('<form id="pin-change"', $simple);
        $this->assertStringContainsString('data-key="delay_ms" readonly>', $simple);
        $this->assertStringContainsString('data-key="brickinstructions" disabled>', $simple);
        $this->assertStringNotContainsString('menu-link', $simple);
        $pin = new Mode('2468');
        file_put_contents("{$this->dir}/config.json", '{"admin": {"pin": "2468"}}');
        $html = $this->render([Mode::COOKIE => $pin->cookieValue()], [], 'de');
        $this->assertStringContainsString('id="pin-current"', $html);
        $this->assertStringContainsString('Eine PIN ist gesetzt', $html);
        $env = $this->render([Mode::COOKIE => 'advanced'], ['STUDSTASH_ADMIN_PIN' => '']);
        $this->assertStringContainsString('No PIN is set', $env, 'an empty variable sets nothing');
        $fromEnv = $this->render([Mode::COOKIE => (new Mode('9999'))->cookieValue()], ['STUDSTASH_ADMIN_PIN' => '9999']);
        $this->assertStringContainsString('STUDSTASH_ADMIN_PIN', $fromEnv);
        $this->assertStringNotContainsString('<form id="pin-change"', $fromEnv);
    }
}
