<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\StudentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The logged-in student's profile and devices. */
class ProfileController extends Controller
{
    /** GET /api/v1/me */
    public function show(Request $request): StudentResource
    {
        return new StudentResource($request->user());
    }

    /** PUT /api/v1/me */
    public function update(UpdateProfileRequest $request): StudentResource
    {
        $user = $request->user();
        $data = $request->validated();

        $update = [];
        if (isset($data['name'])) {
            $update['name'] = $data['name'];
        }
        if (isset($data['nickname'])) {
            $update['nickname'] = $data['nickname'];
        }
        if (isset($data['targetExam'])) {
            $update['target_exam'] = $data['targetExam'];
        }
        if (isset($data['attemptYear'])) {
            $update['attempt_year'] = $data['attemptYear'];
        }

        if (isset($data['email']) && blank($user->email_verified_at)) {
            $update['email'] = mb_strtolower(trim($data['email']));
        }
        if (isset($data['phone']) && filled($data['phone'])) {
            $update['phone'] = preg_replace('/\D/', '', (string) $data['phone']);
        }

        $update['profile_completed_at'] = $user->profile_completed_at ?? now();

        $user->update($update);
        $fresh = $user->fresh();

        if (! $fresh->enrollments()->exists()) {
            \App\Services\Odoo\OdooCrmService::syncLead([
                'name' => $fresh->name,
                'email' => $fresh->email ?? '',
                'phone' => $fresh->phone ?? '',
                'course' => $fresh->target_exam ?? '',
                'source' => 'LMS Registration (' . ($fresh->target_exam ?: 'Course') . ')',
                'notes' => 'Target Attempt Year: ' . ($fresh->attempt_year ?: 'N/A'),
            ]);
        }

        return new StudentResource($fresh);
    }

    /** GET /api/v1/me/devices */
    public function devices(Request $request): AnonymousResourceCollection
    {
        return DeviceResource::collection($request->user()->tokens()->latest('id')->get());
    }

    /** DELETE /api/v1/me/devices/{id} — log out another device. */
    public function destroyDevice(Request $request, int $id): JsonResponse
    {
        $request->user()->tokens()->whereKey($id)->delete();

        return response()->json(['data' => null]);
    }

    /** POST /api/v1/leads/maintenance-capture: captures lead during Maintenance Mode and sends to Odoo CRM. */
    public function maintenanceLead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['required', 'email', 'max:150'],
            'course' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        \App\Models\SupportQuery::create([
            'user_id' => $request->user()?->id,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => mb_strtolower($data['email']),
            'category' => $data['course'] ?: 'Maintenance Lead',
            'channel' => 'whatsapp',
            'status' => 'open',
            'message' => $data['notes'] ?: ('Maintenance Mode Lead Capture (' . ($data['course'] ?: 'General') . ')'),
        ]);

        $odooSent = false;
        if (! $request->user()?->enrollments()->exists()) {
            $sync = \App\Services\Odoo\OdooCrmService::syncLead([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'],
                'course' => $data['course'] ?: 'General',
                'source' => 'LMS Maintenance Capture (' . ($data['course'] ?: 'General') . ')',
                'notes' => $data['notes'] ?? '',
            ]);
            $odooSent = (bool) ($sync['ok'] ?? false);
        }

        return response()->json([
            'data' => ['captured' => true, 'odoo_synced' => $odooSent],
            'message' => 'Thank you! Our team has received your details and will reach out shortly.',
        ]);
    }
}
