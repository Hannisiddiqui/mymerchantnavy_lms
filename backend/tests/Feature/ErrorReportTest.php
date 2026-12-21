<?php

namespace Tests\Feature;

use App\Models\ErrorReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeats_are_counted_and_personal_data_is_masked(): void
    {
        $body = json_encode(['source' => 'website', 'message' => 'Boom for a@b.com 9876543210', 'url' => 'https://x.test/p?token=secret']);
        $this->call('POST', '/api/v1/errors', content: $body)->assertNoContent();
        $this->call('POST', '/api/v1/errors', content: $body)->assertNoContent();
        $this->call('POST', '/api/v1/errors', content: '{"source":"other","message":"no"}')->assertNoContent();

        $this->assertSame(1, ErrorReport::count());
        $report = ErrorReport::first();
        $this->assertSame(['Boom for [email] [number]', 'https://x.test/p', 2], [$report->message, $report->url, $report->times]);
    }

    public function test_server_exceptions_are_caught(): void
    {
        report(new \RuntimeException('server broke'));

        $this->assertDatabaseHas('error_reports', ['source' => 'lms-server', 'message' => 'RuntimeException: server broke']);
    }
}
