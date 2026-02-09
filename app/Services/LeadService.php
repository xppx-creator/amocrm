<?php

namespace App\Services;

use AmoCRM\Client\AmoCRMApiClient;
use App\Helpers\AmoCRMClientHelper;
use App\Jobs\Leads\SyncLeadsResponsibleJob;
use App\Models\Company;
use Illuminate\Support\Facades\Log;

class LeadService
{
    protected AmoCRMApiClient $apiClient;

    public function __construct(AmoCRMClientHelper $amoClient)
    {
        $this->apiClient = $amoClient->connect();
    }

    public function handle(array $item, string $action)
    {
        Log::info('LeadService start');
        if ($action !== 'add') {
            return;
        }
        try {
            $leadId = (int) data_get($item, 'id');
            $lead = $this->apiClient->leads()->getOne($leadId, ['contacts', 'company']);
            $currentResponsible = (int) $lead->getResponsibleUserId();
            $targetResponsible = null;
            $contacts = $lead->getContacts();
            $contactLink = $contacts ? $contacts->first() : null;

            if ($contactLink) {
                $contactId = (int) $contactLink->getId();
                $contact = $this->apiClient->contacts()->getOne($contactId);
                $contactResp = (int) $contact->getResponsibleUserId();

                if ($contactResp > 0) {
                    $targetResponsible = $contactResp;
                }
            }
            if ($targetResponsible === null) {
                $linkedCompany = $lead->getCompany();
                if ($linkedCompany) {
                    $company = Company::where('amocrm_id', (int) $linkedCompany->getId())->first();
                    if ($company && $company->responsible_id) {
                        $targetResponsible = (int) $company->responsible_id;
                    }
                }
            }
            Log::info('Проверка ответственного', [
                'lead_id' => $leadId,
                'current' => $currentResponsible,
                'target' => $targetResponsible,
            ]);

            if ($targetResponsible !== null && $currentResponsible !== $targetResponsible) {
                SyncLeadsResponsibleJob::dispatch($targetResponsible, [$leadId])->onQueue('all-update');
            }
        } catch (\Throwable $e) {
            Log::error('Ошибка LeadService', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
