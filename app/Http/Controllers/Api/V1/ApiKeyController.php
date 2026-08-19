<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiKeyResource;
use App\Services\ApiKeyService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiKeyController extends Controller
{
    use ApiResponse;

    public function __construct(protected ApiKeyService $apiKeys)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $keys = $request->user()->apiKeys()->latest()->get();

        return $this->success(ApiKeyResource::collection($keys), 'OK');
    }

    public function store(Request $request): JsonResponse
    {
        $generated = $this->apiKeys->generate($request->user());

        return $this->success([
            'id' => $generated->apiKey->id,
            'key' => $generated->plainKey,
            'secret' => $generated->plainSecret,
            'preview' => $generated->apiKey->key_preview,
            'created_at' => $generated->apiKey->created_at?->toISOString(),
        ], 'API key dibuat', 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $key = $request->user()->apiKeys()->findOrFail($id);

        $this->apiKeys->revoke($key);

        return $this->success(null, 'API key dinonaktifkan');
    }
}
