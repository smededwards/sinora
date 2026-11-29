<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PwaShareTargetTest extends TestCase
{
    /**
     * Verify that the installed PWA declares the Android share payload fields.
     */
    public function test_manifest_declares_the_android_share_target(): void
    {
        $manifest = json_decode(file_get_contents(dirname(__DIR__, 2).'/public/manifest.webmanifest'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('/share', $manifest['share_target']['action']);
        $this->assertSame('GET', $manifest['share_target']['method']);
        $this->assertSame([
            'title' => 'title',
            'text' => 'text',
            'url' => 'url',
        ], $manifest['share_target']['params']);
    }
}
