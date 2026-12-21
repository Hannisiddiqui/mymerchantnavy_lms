<?php

namespace App\Services\Odoo;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Direct Odoo Enterprise JSON-RPC bridge for LMS leads, registrations, logins, and live chat.
 * Pre-configured for https://mmnin.odoo.com/jsonrpc (db: mmnin) and supports custom overrides in Settings.
 */
class OdooCrmService
{
    private const DEFAULT_URL = 'https://mmnin.odoo.com/jsonrpc';
    private const DEFAULT_DB = 'mmnin';
    private const DEFAULT_UID = 2;
    private const DEFAULT_KEY = 'aac08ac4a2b071a7fd2613b2d3cd08909eb07f5e_oak';

    /**
     * Push or update a student lead/registration directly in Odoo CRM (`crm.lead`)
     * so Weighted Round-Robin auto-allocates it cleanly.
     *
     * @return array{ok: bool, lead_id: ?int, mode: string, message: string}
     */
    public static function syncLead(array $data): array
    {
        $webhook = trim((string) Setting::get('odoo_crm_webhook_url', ''));
        if ($webhook !== '' && ! str_contains($webhook, 'mmnin.odoo.com/jsonrpc')) {
            try {
                $resp = Http::timeout(8)->post($webhook, $data);
                if ($resp->successful()) {
                    return ['ok' => true, 'lead_id' => null, 'mode' => 'webhook', 'message' => 'Sent via Odoo Webhook'];
                }
            } catch (\Throwable $e) {
                Log::warning('Odoo webhook sync failed, falling back to JSON-RPC: ' . $e->getMessage());
            }
        }

        $url = trim((string) Setting::get('odoo_crm_url', self::DEFAULT_URL)) ?: self::DEFAULT_URL;
        $db  = trim((string) Setting::get('odoo_crm_db', self::DEFAULT_DB)) ?: self::DEFAULT_DB;
        $uid = (int) (Setting::get('odoo_crm_uid', (string) self::DEFAULT_UID) ?: self::DEFAULT_UID);
        $key = trim((string) Setting::get('odoo_crm_api_key', self::DEFAULT_KEY)) ?: self::DEFAULT_KEY;

        $rawPhone = preg_replace('/\D/', '', (string) ($data['phone'] ?? ''));
        if (strlen($rawPhone) > 10 && str_starts_with($rawPhone, '91')) {
            $tenDigits = substr($rawPhone, -10);
        } else {
            $tenDigits = strlen($rawPhone) === 10 ? $rawPhone : '';
        }
        $formattedPhone = $tenDigits !== '' ? '+91 ' . $tenDigits : trim((string) ($data['phone'] ?? ''));

        $email  = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $name   = trim((string) ($data['name'] ?? '')) ?: ($tenDigits !== '' ? "Student {$tenDigits}" : ($email ?: 'LMS Lead'));
        $source = trim((string) ($data['source'] ?? 'LMS Portal'));
        $course = trim((string) ($data['course'] ?? ''));
        $notes  = trim((string) ($data['notes'] ?? ''));
        $nowIst = now('Asia/Kolkata');
        $subDateStr = $nowIst->format('d M Y, h:i A');
        $subDateOnly = $nowIst->format('Y-m-d');
        $creationLabel = $nowIst->format('d M Y');
        $periodVal = ($subDateOnly < '2026-11-06') ? 'older' : $subDateOnly;
        $pageUrl = trim((string) ($data['page_url'] ?? 'https://lms.mymerchantnavy.com'));
        $pageTitle = trim((string) ($data['page_title'] ?? 'Student LMS Portal'));

        try {
            // Ensure x_creation_date_period selection option exists for today
            if ($periodVal !== 'older') {
                $cpFld = self::executeKw($url, $db, $uid, $key, 'ir.model.fields', 'search_read', [
                    [['model', '=', 'crm.lead'], ['name', '=', 'x_creation_date_period']],
                ], ['fields' => ['id'], 'limit' => 1]);
                $cpFldId = (int) ($cpFld[0]['id'] ?? 0);
                if ($cpFldId > 0) {
                    $sel = self::executeKw($url, $db, $uid, $key, 'ir.model.fields.selection', 'search', [
                        [['field_id', '=', $cpFldId], ['value', '=', $periodVal]],
                    ], ['limit' => 1]);
                    if (empty($sel)) {
                        self::executeKw($url, $db, $uid, $key, 'ir.model.fields.selection', 'create', [[
                            'field_id' => $cpFldId,
                            'value' => $periodVal,
                            'name' => '📅 ' . $creationLabel,
                            'sequence' => 1,
                        ]]);
                    }
                }
            }

            // 1. Check existing crm.lead (active + archived) by last 10 digits or email
            $existingLeads = [];
            if ($tenDigits !== '' && $email !== '') {
                $existingLeads = self::executeKw($url, $db, $uid, $key, 'crm.lead', 'search_read', [[
                    '|', ['active', '=', true], ['active', '=', false],
                    '|', '|',
                    ['phone', 'ilike', $tenDigits],
                    ['x_WhatsApp', 'ilike', $tenDigits],
                    ['email_from', '=ilike', $email],
                ]], [
                    'fields' => ['id', 'name', 'user_id', 'x_call_count', 'active', 'probability', 'x_repeat_submission_count', 'x_submission_history_html', 'x_form_source', 'x_page_url', 'x_page_title', 'city', 'x_course', 'create_date'],
                    'order' => 'x_call_count desc, active desc, id asc',
                    'limit' => 5,
                ]);
            } elseif ($tenDigits !== '') {
                $existingLeads = self::executeKw($url, $db, $uid, $key, 'crm.lead', 'search_read', [[
                    '|', ['active', '=', true], ['active', '=', false],
                    '|',
                    ['phone', 'ilike', $tenDigits],
                    ['x_WhatsApp', 'ilike', $tenDigits],
                ]], [
                    'fields' => ['id', 'name', 'user_id', 'x_call_count', 'active', 'probability', 'x_repeat_submission_count', 'x_submission_history_html', 'x_form_source', 'x_page_url', 'x_page_title', 'city', 'x_course', 'create_date'],
                    'order' => 'x_call_count desc, active desc, id asc',
                    'limit' => 5,
                ]);
            } elseif ($email !== '') {
                $existingLeads = self::executeKw($url, $db, $uid, $key, 'crm.lead', 'search_read', [[
                    '|', ['active', '=', true], ['active', '=', false],
                    ['email_from', '=ilike', $email],
                ]], [
                    'fields' => ['id', 'name', 'user_id', 'x_call_count', 'active', 'probability', 'x_repeat_submission_count', 'x_submission_history_html', 'x_form_source', 'x_page_url', 'x_page_title', 'city', 'x_course', 'create_date'],
                    'order' => 'x_call_count desc, active desc, id asc',
                    'limit' => 5,
                ]);
            }

            if (! empty($existingLeads) && is_array($existingLeads)) {
                $lead = $existingLeads[0];
                $fallbackUid = 0;
                foreach ($existingLeads as $cand) {
                    $cUid = is_array($cand['user_id'] ?? null) ? (int) ($cand['user_id'][0] ?? 0) : 0;
                    if ($cUid > 0 && $cUid !== $uid && (((int) ($cand['x_call_count'] ?? 0)) > 0 || $fallbackUid === 0)) {
                        $fallbackUid = $cUid;
                    }
                    if (! $lead['active'] && $cand['active']) {
                        $lead = $cand;
                    }
                }
                if (((int) (is_array($lead['user_id'] ?? null) ? ($lead['user_id'][0] ?? 0) : 0)) === $uid && $fallbackUid > 0) {
                    $lead['user_id'] = [$fallbackUid, ''];
                }
                $leadId = (int) $lead['id'];
                $newRepeatCount = ((int) ($lead['x_repeat_submission_count'] ?? 0)) + 1;

                $newRow = '<tr style="border-bottom:1px solid #f1f5f9;">'
                    . '<td style="padding:7px 12px;font-weight:600;color:#0f172a;white-space:nowrap;">' . e($subDateStr) . '</td>'
                    . '<td style="padding:7px 12px;color:#334155;">' . e($source) . '</td>'
                    . '<td style="padding:7px 12px;"><a href="' . e($pageUrl) . '" target="_blank" style="color:#0284c7;text-decoration:none;">' . e($pageTitle) . ' ↗</a></td>'
                    . '<td style="padding:7px 12px;color:#475569;">' . e((string) ($data['city'] ?? '—')) . '</td>'
                    . '<td style="padding:7px 12px;">' . ($course !== '' ? '<span style="background:#eff6ff;color:#1e40af;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:600;">' . e($course) . '</span>' : '—') . '</td>'
                    . '</tr>';

                $hist = (string) ($lead['x_submission_history_html'] ?? '');
                if (str_contains($hist, '<tbody>')) {
                    $updatedHist = str_replace('<tbody>', '<tbody>' . $newRow, $hist);
                } else {
                    $initRow = '<tr style="border-bottom:1px solid #f1f5f9;background:#fcfcfc;">'
                        . '<td style="padding:7px 12px;font-weight:600;color:#64748b;white-space:nowrap;">' . e((string) ($lead['create_date'] ?: 'Initial Submission')) . ' <span style="font-size:10px;background:#e2e8f0;color:#475569;padding:1px 5px;border-radius:3px;margin-left:4px;">INITIAL</span></td>'
                        . '<td style="padding:7px 12px;color:#334155;">' . e((string) ($lead['x_form_source'] ?: 'Website Lead')) . '</td>'
                        . '<td style="padding:7px 12px;">' . e((string) ($lead['x_page_title'] ?: 'Website Page')) . '</td>'
                        . '<td style="padding:7px 12px;color:#475569;">' . e((string) ($lead['city'] ?: '—')) . '</td>'
                        . '<td style="padding:7px 12px;">' . e((string) ($lead['x_course'] ?: '—')) . '</td>'
                        . '</tr>';
                    $updatedHist = '<div style="border:1px solid #e2e8f0;border-radius:6px;overflow:hidden;background:#fff;margin-top:4px;">'
                        . '<table style="width:100%;border-collapse:collapse;font-size:13px;text-align:left;">'
                        . '<thead><tr style="background:#f8fafc;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:0.5px;border-bottom:1px solid #e2e8f0;">'
                        . '<th style="padding:8px 12px;font-weight:600;">Submission Date</th><th style="padding:8px 12px;font-weight:600;">Form Source</th>'
                        . '<th style="padding:8px 12px;font-weight:600;">Page Link</th><th style="padding:8px 12px;font-weight:600;">City</th><th style="padding:8px 12px;font-weight:600;">Course</th>'
                        . '</tr></thead><tbody>' . $newRow . $initRow . '</tbody></table></div>';
                }

                $upd = array_filter([
                    'active' => true,
                    'lost_reason_id' => false,
                    'stage_id' => 1,
                    'x_status_id' => 57,
                    'x_sub_status_id' => 57,
                    'x_lead_date_period' => 'not_changed',
                    'x_submission_history_html' => $updatedHist,
                    'x_repeat_submission_count' => $newRepeatCount,
                    'x_submission_date' => $subDateStr,
                    'x_submission_date_only' => $subDateOnly,
                    'x_creation_date' => $creationLabel,
                    'x_creation_date_period' => $periodVal,
                    'contact_name' => $name,
                    'email_from' => $email ?: null,
                    'phone' => $formattedPhone ?: null,
                    'x_WhatsApp' => $formattedPhone ?: null,
                    'x_course' => $course ?: null,
                ], fn ($v) => $v !== null);
                if (isset($lead['probability']) && (float) $lead['probability'] <= 0.0) {
                    $upd['probability'] = 12.1;
                }

                $existingName = (string) ($lead['name'] ?? '');
                if ($existingName !== '' && preg_match('/\s*-\s*\d{1,2}\s+[A-Za-z]{3}\s+\d{4}$/', $existingName)) {
                    $upd['name'] = preg_replace('/\s*-\s*\d{1,2}\s+[A-Za-z]{3}\s+\d{4}$/', ' - ' . $creationLabel, $existingName);
                }

                $existingUid = is_array($lead['user_id'] ?? null) ? (int) ($lead['user_id'][0] ?? 0) : 0;
                if ($existingUid > 0 && $existingUid !== $uid) {
                    $upd['user_id'] = $existingUid;
                    $upd['x_assigned_date_only'] = $subDateOnly;
                }

                self::executeKw($url, $db, $uid, $key, 'crm.lead', 'write', [[$leadId], $upd], [
                    'context' => ['skip_change_date' => true, 'mail_auto_subscribe_no_notify' => true, 'tracking_disable' => true],
                ]);
                self::executeKw($url, $db, $uid, $key, 'crm.lead', 'message_post', [[$leadId]], [
                    'body' => '<p>🔄 <strong>Repeat Activity / Synced from ' . e($source) . '</strong> (' . e($subDateStr) . ' IST)'
                        . ($existingUid > 0 && $existingUid !== $uid ? '<br>Kept assigned to same salesperson under <strong>Assigned Leads</strong>.' : '')
                        . ($course !== '' ? '<br>Course: ' . e($course) : '')
                        . ($notes !== '' ? '<br>Details: ' . e($notes) : '')
                        . '</p>',
                    'subtype_xmlid' => 'mail.mt_note',
                ]);

                return ['ok' => true, 'lead_id' => $leadId, 'mode' => 'updated', 'message' => "Updated Odoo Lead #{$leadId}"];
            }

            // 2. Create new crm.lead in Sales Team #1 (Weighted Round-Robin #362 allocates it)
            $vals = [
                'name' => "{$name} - {$source}",
                'contact_name' => $name,
                'email_from' => $email ?: false,
                'phone' => $formattedPhone ?: false,
                'x_WhatsApp' => $formattedPhone ?: false,
                'x_form_source' => $source,
                'x_course' => $course ?: false,
                'x_page_url' => $pageUrl,
                'x_page_title' => $pageTitle,
                'x_submission_date' => $subDateStr,
                'x_submission_date_only' => $subDateOnly,
                'x_creation_date' => $creationLabel,
                'x_creation_date_period' => $periodVal,
                'description' => implode("\n", array_filter([
                    "--- {$source} ---",
                    "Name: {$name}",
                    $formattedPhone !== '' ? "Phone / WhatsApp: {$formattedPhone}" : null,
                    $email !== '' ? "Email: {$email}" : null,
                    $course !== '' ? "Course: {$course}" : null,
                    $notes !== '' ? "Notes: {$notes}" : null,
                    "Timestamp: {$subDateStr} IST",
                ])),
                'type' => 'opportunity',
                'stage_id' => 1,
                'x_status_id' => 57,
                'x_sub_status_id' => 57,
                'team_id' => 1,
            ];

            $res = self::executeKw($url, $db, $uid, $key, 'crm.lead', 'create', [$vals]);
            $newId = is_array($res) ? (int) ($res[0] ?? 0) : (int) $res;

            return ['ok' => $newId > 0, 'lead_id' => $newId ?: null, 'mode' => 'created', 'message' => "Created Odoo Lead #{$newId}"];
        } catch (\Throwable $e) {
            Log::warning('Odoo JSON-RPC sync failed: ' . $e->getMessage());
            return ['ok' => false, 'lead_id' => null, 'mode' => 'error', 'message' => $e->getMessage()];
        }
    }

    /** Permanently deletes this person's CRM leads and contact. Throws when Odoo cannot be reached. */
    public static function erase(string $email, string $phone): void
    {
        $url = trim((string) Setting::get('odoo_crm_url', self::DEFAULT_URL)) ?: self::DEFAULT_URL;
        $db = trim((string) Setting::get('odoo_crm_db', self::DEFAULT_DB)) ?: self::DEFAULT_DB;
        $uid = (int) (Setting::get('odoo_crm_uid', (string) self::DEFAULT_UID) ?: self::DEFAULT_UID);
        $key = trim((string) Setting::get('odoo_crm_api_key', self::DEFAULT_KEY)) ?: self::DEFAULT_KEY;

        // "=ilike" treats _ and % as wildcards: escape them, or another person's address could match.
        $pattern = addcslashes($email, '\\%_');

        foreach (['crm.lead' => 'email_from', 'res.partner' => 'email'] as $model => $emailField) {
            $any = [];
            if ($email !== '') {
                $any[] = [$emailField, '=ilike', $pattern];
            }
            if ($phone !== '') {
                $any[] = ['phone_sanitized', 'like', $phone];
            }
            if (! $any) {
                return;
            }
            $domain = [...array_fill(0, count($any) - 1, '|'), ...$any];
            if ($model === 'res.partner') {
                $domain = [['user_ids', '=', false], ...$domain]; // never a staff login
            }
            $ids = self::executeKw($url, $db, $uid, $key, $model, 'search', [$domain], ['context' => ['active_test' => false]]);
            if ($ids) {
                self::executeKw($url, $db, $uid, $key, $model, 'unlink', [$ids]);
            }
        }
    }

    /** Execute a JSON-RPC call against Odoo's object service. */
    private static function executeKw(string $url, string $db, int $uid, string $key, string $model, string $method, array $args, ?array $kwargs = null): mixed
    {
        $rpcArgs = [$db, $uid, $key, $model, $method, $args];
        if ($kwargs !== null) {
            $rpcArgs[] = $kwargs;
        }

        $resp = Http::timeout(10)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($url, [
                'jsonrpc' => '2.0',
                'method' => 'call',
                'params' => [
                    'service' => 'object',
                    'method' => 'execute_kw',
                    'args' => $rpcArgs,
                ],
                'id' => 1,
            ]);

        if (! $resp->successful()) {
            throw new \RuntimeException("HTTP {$resp->status()} from Odoo");
        }

        $json = $resp->json();
        if (isset($json['error'])) {
            $msg = $json['error']['data']['message'] ?? $json['error']['message'] ?? 'Odoo RPC error';
            throw new \RuntimeException($msg);
        }

        return $json['result'] ?? null;
    }
}
