<?php

namespace Tests\Feature\Dashboard;

use Tests\DatabaseTestCase;

class RevenueAndStatisticsTest extends DatabaseTestCase
{
    public function test_dashboard_pages_render_for_staff()
    {
        $this->signIn('admin');

        $this->get('/')->assertOk()->assertViewIs('index');
        $this->get('/home')->assertOk()->assertViewIs('home');
    }

    public function test_admin_revenue_lists_delivered_totals_per_pharmacy()
    {
        $pharmacy = $this->createPharmacy(['pharmacy_name' => 'Seif']);
        $client = $this->createClient();
        $this->createOrder($pharmacy, $client, ['status' => 'Delivered', 'price' => 30]);
        $this->createOrder($pharmacy, $client, ['status' => 'Delivered', 'price' => 12]);
        $this->createOrder($pharmacy, $client, ['status' => 'New', 'price' => 99]);
        $this->signIn('admin');

        $this->get('/revenue')->assertOk()->assertViewIs('revenue.index');
        $this->app->forgetInstance('datatables.request');
        $this->getJson('/revenue', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('data.0.Pharmacy Name', 'Seif')
            ->assertJsonPath('data.0.Total Orders', 2)
            ->assertJsonPath('data.0.Total Revenue', '42 $');
    }

    public function test_pharmacy_revenue_shows_only_its_delivered_orders()
    {
        $pharmacy = $this->createPharmacy();
        $client = $this->createClient();
        $this->createOrder($pharmacy, $client, ['status' => 'Delivered', 'price' => 30]);
        $this->createOrder($pharmacy, $client, ['status' => 'Processing', 'price' => 99]);
        $this->createOrder($this->createPharmacy(), $client, ['status' => 'Delivered', 'price' => 50]);
        $this->signIn($pharmacy->user);

        $this->get('/revenue')->assertOk()->assertViewHas('orders', 1)->assertViewHas('revenues', 30);
    }

    public function test_doctors_cannot_see_revenue()
    {
        $this->signIn('doctor');

        $this->get('/revenue')->assertForbidden();
    }

    public function test_status_chart_counts_orders_by_status_for_each_role()
    {
        $pharmacy = $this->createPharmacy();
        $doctor = $this->createDoctor($pharmacy);
        $client = $this->createClient();
        $this->createOrder($pharmacy, $client, ['status' => 'New']);
        $this->createOrder($pharmacy, $client, ['status' => 'New']);
        $this->createOrder($pharmacy, $client, ['status' => 'Delivered']);
        $this->createOrder($this->createPharmacy(), $client, ['status' => 'Canceled']);

        $this->signIn('admin');
        $this->getJson('/status/statusbarchart')
            ->assertOk()
            ->assertJson(['labels' => ['New', 'Processing', 'WaitingForUserConfirmation', 'Canceled', 'Delivered'], 'data' => [2, 0, 0, 1, 1]]);

        $this->signIn($pharmacy->user);
        $this->getJson('/status/statuspiechart')->assertOk()->assertJsonPath('data', [2, 0, 0, 0, 1]);

        $this->signIn($doctor->user);
        $this->getJson('/status/statuspiechart')->assertOk()->assertJsonPath('data', [2, 0, 0, 0, 1]);
    }
}
