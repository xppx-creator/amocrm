<?php

namespace App\Jobs\Company;

use AmoCRM\Models\CompanyModel;
use App\Helpers\AmoCRMClientHelper;
use App\Jobs\Contacts\SyncContactsJob;
use App\Jobs\Leads\SyncLeadsResponsibleJob;
use App\Jobs\Tasks\SyncAmoTasksJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CompanyRelationsJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, Queueable, InteractsWithQueue, SerializesModels;

    public int $uniqueFor = 300; // 5 минут

    public function __construct(public int $companyAmocrmId, public int $responsibleId) {}


    public function handle(AmoCRMClientHelper $amoHelper): void
    {
        $apiClient = $amoHelper->connect();
        $company = new CompanyModel();
        $company->setId($this->companyAmocrmId);

        try {
            $links = $apiClient->companies()->getLinks($company);
        } catch (\Throwable $e) {
            Log::warning('Ошибка связей', [
                'company_id' => $this->companyAmocrmId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
        $leadIds = [];
        $contactIds = [];

        foreach ($links as $link) {
            if ($link->to_entity_type === 'leads') {
                $leadIds[] = (int) $link->to_entity_id;
            } elseif ($link->to_entity_type === 'contacts') {
                $contactIds[] = (int) $link->to_entity_id;
            }
        }
        $leadIds = array_values(array_unique($leadIds));
        $contactIds = array_values(array_unique($contactIds));

        SyncLeadsResponsibleJob::dispatch($this->responsibleId, $leadIds)->onQueue('all-update');
        SyncContactsJob::dispatch($this->responsibleId, $contactIds)->onQueue('all-update');
        SyncAmoTasksJob::dispatch($this->responsibleId, $this->companyAmocrmId, $leadIds, $contactIds)->onQueue('all-update');
        SyncCompanyByIdJob::dispatch($this->companyAmocrmId)->onQueue('all-update');
    }
}
