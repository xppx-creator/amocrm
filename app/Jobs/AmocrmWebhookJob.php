<?php

namespace App\Jobs;

use App\Models\ChangeLog;
use App\Services\CompanyService;
use App\Services\LeadService;
use App\Services\PostcodeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AmocrmWebhookJob implements ShouldQueue
{
    use Queueable, SerializesModels, Dispatchable, InteractsWithQueue;

    public function __construct(private array $payload) {}

    public function handle(PostcodeService $postcodeService, LeadService $leadService, CompanyService $companyService): void
    {
        Log::info('ProccessAmoWebhookJob filter');
        $object = collect($this->payload)->keys()->reject(fn ($key) => $key === 'account')->first();
        if (!$object) {
            return;
        }
        $action = collect(data_get($this->payload, $object, []))->keys()->first();
        if ($action === 'delete' || !$action) {
            return;
        }
        $items = data_get($this->payload, "$object.$action", []);
        Log::info('Filter data', [
            'object' => $object,
            'action' => $action,
            'items' => $items,
        ]);
        foreach ($items as $item) {
            if ($object === 'catalogs') {
                $postcodeService->handle($item);
            }
            if ($object === 'leads') {
                $leadService->handle($item, $action);
            }
            if ($object === 'contacts') {
                if (data_get($item, 'type') !== 'company') {
                    continue;
                }
                ChangeLog::create([
                    'amocrm_id' => (string) data_get($item, 'id'),
                    'created_by' => data_get($item, 'responsible_user_id'),
                    'payload' => json_encode($this->payload, JSON_UNESCAPED_UNICODE),
                ]);

                $companyService->handle($item, $action);
            }
        }
    }
}
