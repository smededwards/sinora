<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BrowserExtensionTest extends TestCase
{
    /**
     * Verify that the browser extension exposes the required Manifest V3 entry points.
     */
    public function test_manifest_defines_the_save_popup_and_local_host_permission(): void
    {
        $manifest = json_decode(file_get_contents(dirname(__DIR__, 2).'/browser-extension/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(3, $manifest['manifest_version']);
        $this->assertSame('popup.html', $manifest['action']['default_popup']);
        $this->assertSame('options.html', $manifest['options_page']);
        $this->assertContains('storage', $manifest['permissions']);
        $this->assertContains('https://app.sinora.local/*', $manifest['host_permissions']);
    }
}
