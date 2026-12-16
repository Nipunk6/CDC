<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_answers_a_short_api_status(): void
    {
        $this->get('/')->assertOk()->assertExactJson(['name' => 'CDC API', 'status' => 'ok']);
    }
}
