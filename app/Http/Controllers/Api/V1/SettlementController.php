<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SettlementResource;
use App\Models\Settlement;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettlementController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $paginator = Settlement::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return $this->success([
            'items' => SettlementResource::collection($paginator->items()),
            'pagination' => $this->pagination($paginator),
        ], 'OK');
    }
}
