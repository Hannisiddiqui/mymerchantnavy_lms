<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ErrorReport;
use Illuminate\Http\Request;

/** Browsers post their script errors here. Open to everyone (errors happen before sign-in), so it is small and throttled. */
class ErrorReportController extends Controller
{
    public function __invoke(Request $request)
    {
        // Read the raw body: the sites send it as plain text so the browser needs no permission round trip.
        $body = json_decode(substr($request->getContent(), 0, 8000), true);
        $text = fn (string $key) => is_string($body[$key] ?? null) ? $body[$key] : null;

        if (in_array($text('source'), ['student-site', 'website'], true) && $text('message') !== null) {
            ErrorReport::capture($text('source'), $text('message'), $text('url'), $text('detail'));
        }

        return response()->noContent();
    }
}
