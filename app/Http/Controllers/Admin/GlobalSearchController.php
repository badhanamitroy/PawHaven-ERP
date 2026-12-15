<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminGlobalSearchService;
use App\Services\BusinessAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    public function __invoke(
        Request $request,
        AdminGlobalSearchService $searchService,
        BusinessAccessService $businessAccess,
    ): JsonResponse {
        $user = $request->user();
        abort_unless(
            $user instanceof User && ($user->isAdmin() || $businessAccess->hasBusinessAccess($user)),
            403,
        );

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:'.AdminGlobalSearchService::MAX_QUERY_LENGTH],
        ]);

        return response()->json(
            $searchService->search($user, (string) ($validated['q'] ?? '')),
        );
    }
}
