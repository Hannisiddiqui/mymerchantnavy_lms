<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Services\Odoo\OdooCrmService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Sends waiting leads to Odoo. A failed one is tried again later (2, 4, 8 … minutes, at most every 6 hours), never dropped. */
class SyncLeads extends Command
{
    protected $signature = 'leads:sync';

    protected $description = 'Send pending leads to Odoo CRM';

    public function handle(): int
    {
        // shortcut: one at a time, 50 a minute; move to parallel queue jobs if leads ever back up.
        $due = Lead::where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('attempts')->orderBy('id')->limit(50)->get();

        foreach ($due as $lead) {
            $result = OdooCrmService::syncLead($lead->data);
            $attempts = $lead->attempts + 1;

            $lead->update($result['ok']
                ? ['status' => 'synced', 'attempts' => $attempts, 'odoo_lead_id' => $result['lead_id'], 'synced_at' => now(), 'last_error' => null]
                : ['attempts' => $attempts, 'last_error' => mb_substr($result['message'], 0, 500), 'next_attempt_at' => now()->addMinutes(min(2 ** min($attempts, 9), 360))]);

            if (! $result['ok'] && $attempts === 5) {
                Log::error("Lead #{$lead->id} has failed to reach Odoo 5 times: {$result['message']}");
            }
        }

        return self::SUCCESS;
    }
}
