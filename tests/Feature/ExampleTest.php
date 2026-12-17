<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guests_are_redirected_to_oidc_login()
    {
        $this->get('/')->assertRedirect(route('oidc.login'));
    }
}
