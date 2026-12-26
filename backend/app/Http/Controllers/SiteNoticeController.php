<?php

namespace App\Http\Controllers;

use App\Services\SiteNoticeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteNoticeController extends Controller
{
    public function index(Request $request, SiteNoticeService $notices): JsonResponse
    {
        return ApiResponse::success($notices->inbox($request->user()));
    }

    public function register(Request $request, SiteNoticeService $notices): JsonResponse
    {
        $input = $request->validate(['token' => ['required', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_-]+\]$/']]);
        $notices->register($request->user(), $input['token']);
        return ApiResponse::success(null, 'Avisos activados.');
    }
}
