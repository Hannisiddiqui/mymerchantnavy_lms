<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadSyncTest extends TestCase
{
    use RefreshDatabase;

    private function capture(): Lead
    {
        return Lead::capture(['name' => 'A Student', 'phone' => '9876543210', 'email' => 'A@Example.com', 'source' => 'LMS Test']);
    }

    public function test_a_lead_survives_odoo_being_down_and_is_sent_later(): void
    {
        Setting::set('odoo_crm_webhook_url', '', 'test');
        $down = true;
        Http::fake(function ($request) use (&$down) {
            $method = $request['params']['args'][4]; // searches find nothing, create returns the new lead id

            return $down ? Http::response('', 500) : Http::response(['result' => $method === 'create' ? 7 : []]);
        });

        $lead = $this->capture();
        Http::assertNothingSent(); // the student never waits for Odoo

        $this->artisan('leads:sync');
        $this->assertSame(['pending', 1], [$lead->refresh()->status, $lead->attempts]);
        $this->assertTrue($lead->next_attempt_at->isFuture());

        $down = false;
        $this->travel(10)->minutes();
        $this->artisan('leads:sync');
        $this->assertSame(['synced', 7], [$lead->refresh()->status, $lead->odoo_lead_id]);
    }

    public function test_the_same_waiting_lead_is_not_saved_twice(): void
    {
        $this->capture();
        $this->capture();

        $this->assertSame(1, Lead::count());
    }
}
