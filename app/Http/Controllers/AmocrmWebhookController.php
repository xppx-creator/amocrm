<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Jobs\AmocrmWebhookJob;

class AmocrmWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $data = $request->all();
        $payload = data_get($data,'payload') ?? $data;
        // Log - debug
        Log::debug("webhook: ", [
            'payload' => $payload
        ]);
        // Диспатчим джоб-оркестратор, который фильтрует хук
        AmocrmWebhookJob::dispatch($payload);
        return response()->json(['ok' => true]);
    }
}
