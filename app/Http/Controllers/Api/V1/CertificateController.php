<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificateService) {}

    /**
     * Get paginated list of user certificates.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min((int) $request->query('per_page', 15), 50);

        $result = $this->certificateService->getUserCertificates($user, $perPage);

        return $this->success($result, 'Certificates retrieved successfully.');
    }

    /**
     * Get single certificate details.
     */
    public function show(Request $request, string|int $id): JsonResponse
    {
        $user = $request->user();
        $result = $this->certificateService->getCertificate($user, $id);

        if (! $result) {
            return $this->error('Certificate not found.', 404);
        }

        return $this->success($result, 'Certificate retrieved successfully.');
    }
}
