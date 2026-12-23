<?php

namespace Tests\Feature;

use Tests\TestCase;
use Yajra\DataTables\Html\Builder;

class LaravelUpgradeTest extends TestCase
{
    public function test_tables_initialise_after_the_vite_bundle_registers_its_buttons()
    {
        $script = app(Builder::class)->setTableId('medicine-table')->scripts()->toHtml();

        $this->assertStringContainsString('$(function(){', $script);
        $this->assertStringNotContainsString('DOMContentLoaded', $script);
    }

    public function test_verification_form_posts_to_the_web_resend_route()
    {
        $this->assertSame(url('/email/resend'), route('verification.resend'));
    }
}
