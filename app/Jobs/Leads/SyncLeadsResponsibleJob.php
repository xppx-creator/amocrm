<?php

namespace App\Jobs\Leads;

use AmoCRM\Collections\Leads\LeadsCollection;
use AmoCRM\Models\LeadModel;
use App\Helpers\AmoCRMClientHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncLeadsResponsibleJob implements ShouldQueue
{
    use Queueable, Dispatchable, InteractsWithQueue, SerializesModels;

    public function __construct(public int $responsibleId, public array $leadIds) {}

    public function handle(AmoCRMClientHelper $amoHelper): void
    {
        $apiClient = $amoHelper->connect();
        Log::info('SyncLeadsResponsibleJob старт');

        if (empty($this->leadIds)) {
            Log::info('Нет сделок для обновления');
            return;
        }
        $models = [];
        foreach ($this->leadIds as $leadId) {
            $lead = new LeadModel();
            $lead->setId((int) $leadId);
            $lead->setResponsibleUserId($this->responsibleId);
            $models[] = $lead;
        }
        foreach (array_chunk($models, 200) as $chunkModels) {
            $collection = new LeadsCollection();
            foreach ($chunkModels as $model) {
                $collection->add($model);
            }

            if ($collection->count() > 0) {
                $apiClient->leads()->update($collection);
            }
        }

        Log::info('Сделки обновлены', ['count' => count($this->leadIds)]);
    }
}
