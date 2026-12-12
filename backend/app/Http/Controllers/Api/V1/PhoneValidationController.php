<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Phone\PhoneValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint for WordPress forms & external integrations to validate student phone numbers.
 * Supports third-party telecom lookups when configured, or returns graceful fallback.
 */
class PhoneValidationController extends Controller
{
    public function __construct(
        protected PhoneValidationService $phoneService
    ) {}

    /**
     * POST /api/v1/phone/validate
     *
     * Body: { "phone": "9820123456", "country_code": "IN" }
     */
    public function validatePhone(Request $request): JsonResponse
    {
        $request->validate([
            'phone'        => 'required|string',
            'country_code' => 'nullable|string|max:5',
        ]);

        $phone = (string) $request->input('phone');
        $countryCode = (string) $request->input('country_code', 'IN');

        $result = $this->phoneService->validate($phone, $countryCode);

        $httpStatus = $result['valid'] ? 200 : 422;

        return response()->json([
            'data' => $result,
        ], $httpStatus);
    }
}

