<?php

namespace App\Jobs\Company;

use AmoCRM\Collections\CompaniesCollection;
use AmoCRM\Models\CompanyModel;
use App\Helpers\AmoCRMClientHelper;
use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncAllCompaniesJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, Queueable, InteractsWithQueue, SerializesModels;

    public function __construct() {}

    public function handle(AmoCRMClientHelper $amoHelper): void
    {
        Log::info('SyncAllCompaniesJob старт');
        $apiClient = $amoHelper->connect();
        $query = Company::query()
            ->where('is_special_responsible', false);
        $query->chunk(100, function ($companies) use ($apiClient) {
            if ($companies->isEmpty()) {
                Log::info('Компаний нет');
                return;
            }
            $collection = new CompaniesCollection();
            $amocrmIds = [];
            foreach ($companies as $company) {
                try {
                    $model = new CompanyModel();
                    $model->setId((int) $company->amocrm_id);
                    $model->setResponsibleUserId((int) $company->responsible_id);
                    $collection->add($model);

                    $amocrmIds[] = $company->amocrm_id;
                } catch (\Throwable $e) {
                    Log::error('Ошибка подготовки CompanyModel', [
                        'company_id' => $company->amocrm_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            try {
                if ($collection->count() > 0) {
                    $apiClient->companies()->update($collection);
                }
            } catch (\Throwable $e) {
                Log::error('Ошибка обновления', [
                    'error' => $e->getMessage(),
                ]);
                throw $e;
            }
            if (!empty($amocrmIds)) {
                Company::query()
                    ->whereIn('amocrm_id', $amocrmIds)
                    ->update(['last_sync_at' => now()]);
            }
        });
        Log::info('SyncAllCompaniesJob завершён');
    }
}
