<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_sinora_page_loads(): void
    {
        $this->get('/')->assertOk();
    }

    /**
     * Verify that Android share requests open the Sinora reader shell.
     */
    public function test_android_share_target_loads_the_sinora_shell(): void
    {
        $this->get('/share?url=https%3A%2F%2Fexample.test%2Fstory')->assertOk();
    }
}
