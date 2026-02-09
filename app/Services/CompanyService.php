<?php

namespace App\Services;

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Models\CompanyModel;
use App\Helpers\AmoCRMClientHelper;
use App\Jobs\Company\SyncCompanyByIdJob;
use App\Jobs\Contacts\SyncContactsJob;
use App\Jobs\Leads\SyncLeadsResponsibleJob;
use App\Jobs\Tasks\SyncAmoTasksJob;
use App\Models\Company;
use App\Models\Postcode;
use Illuminate\Support\Facades\Log;

class CompanyService
{
    protected AmoCRMApiClient $apiClient;

    public function __construct(AmoCRMClientHelper $amoClient)
    {
        $this->apiClient = $amoClient->connect();
    }

    public function handle(array $payload, string $action): Company
    {

        Log::info('CompanyService start');
        $amocrmId = (int) data_get($payload, 'id');
        $incomingResponsible = (int) (data_get($payload, 'responsible_user_id') ?? 0);
        $customFields = (array) (data_get($payload, 'custom_fields', []) ?? []);

        $postcode = $this->getPostcode($customFields);
        if ($postcode === null) {
            return Company::firstOrNew(['amocrm_id' => $amocrmId]);
        }
        $specialResponsible = $this->getSpecialResponsible($customFields);

        $company = Company::firstOrNew(['amocrm_id' => $amocrmId]);

        if ($action === 'add') {
            $responsibleId = $specialResponsible
                ? $incomingResponsible
                : $this->resolveResponsibleByPostcode($postcode, $incomingResponsible);

            $company->postcode = $postcode;
            $company->responsible_id = $responsibleId;
            $company->is_special_responsible = $specialResponsible ? 1 : 0;
            $company->save();

            Log::info('Компания сохранена', [
                'amocrm_id' => $company->amocrm_id,
                'postcode' => $company->postcode,
                'responsible_id' => $company->responsible_id,
                'is_special_responsible' => (int) $company->is_special_responsible,
                'action' => $action,
            ]);

            if (! $specialResponsible && $responsibleId > 0) {
                $this->dispatchResponsibleJobs($company, $responsibleId);
            }

            return $company;
        }

        if ($action === 'update') {
            $company->exists ? $company->refresh() : null;

            $company->postcode = $postcode;
            $company->is_special_responsible = $specialResponsible ? 1 : 0;

            if ($specialResponsible) {
                $company->save();
                Log::info('Company saved', [
                    'amocrm_id' => $company->amocrm_id,
                    'postcode' => $company->postcode,
                    'responsible_id' => $company->responsible_id,
                    'is_special_responsible' => (int) $company->is_special_responsible,
                    'action' => $action,
                ]);
                return $company;
            }
            $resolvedResponsible = $this->resolveResponsibleByPostcode($postcode, $incomingResponsible);
            $dbResponsible = (int) ($company->responsible_id ?? 0);

            $shouldDispatch = ($incomingResponsible !== $dbResponsible) || ($resolvedResponsible !== $dbResponsible);
            if ($shouldDispatch) {
                $company->responsible_id = $resolvedResponsible;
            }
            $company->save();
            Log::info('Компания сохранена', [
                'amocrm_id' => $company->amocrm_id,
                'postcode' => $company->postcode,
                'responsible_id' => $company->responsible_id,
                'action' => $action
            ]);
            if ($shouldDispatch && $resolvedResponsible > 0) {
                $this->dispatchResponsibleJobs($company, $resolvedResponsible);
            }
            return $company;
        }
        return $company;
    }

    protected function getPostcode(array $fields): ?int
    {
        $raw = $this->getCustomFieldValue($fields, 'Индекс', null);
        if ($raw === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '' || strlen($digits) !== 6) {
            return null;
        }

        return (int) $digits;
    }

    protected function getSpecialResponsible(array $fields): bool
    {
        $raw = $this->getCustomFieldValue($fields, 'Спец. ответственный', null);
        if ($raw === null) {
            return false;
        }
        $flag = trim((string) $raw);
        return $flag === '1' || mb_strtolower($flag) === 'true' || mb_strtolower($flag) === 'да';
    }
    protected function getCustomFieldValue(array $fields, string $fieldName, $default = null)
    {
        foreach ($fields as $field) {
            if (data_get($field, 'name') === $fieldName) {
                return data_get($field, 'values.0.value') ?? $default;
            }
        }
        return $default;
    }

    protected function resolveResponsibleByPostcode(int $postcode, int $fallbackResponsible): int
    {
        $row = Postcode::query()
            ->where('from', '<=', $postcode)
            ->where('to', '>=', $postcode)
            ->first();

        if ($row && (int) $row->responsible_id > 0) {
            return (int) $row->responsible_id;
        }

        return $fallbackResponsible;
    }

    protected function dispatchResponsibleJobs(Company $company, int $responsibleId): void
    {
        [$leadIds, $contactIds] = $this->getLinkIds((int) $company->amocrm_id);
        Log::info('Связи контактов', [
            'link' => $contactIds,
        ]);

        SyncLeadsResponsibleJob::dispatch($responsibleId, $leadIds)->onQueue('all-update');
        SyncContactsJob::dispatch($responsibleId, $contactIds)->onQueue('all-update');
        SyncAmoTasksJob::dispatch($responsibleId, $company->amocrm_id, $leadIds, $contactIds)->onQueue('all-update');
        SyncCompanyByIdJob::dispatch( $company->amocrm_id)->onQueue('all-update');

    }

    protected function getLinkIds(int $companyId): array
    {
        $company = new CompanyModel();
        $company->setId($companyId);

        $links = $this->apiClient->companies()->getLinks($company);

        foreach ($links as $link) {
            Log::info('Связи компании', [
                'to_entity_type' => $link->to_entity_type,
                'to_entity_id' => $link->to_entity_id,
            ]);
            break;
        }
        Log::info('Кол-во связей компании', [
            'company_id' => $companyId,
            'count' => $links ? $links->count() : null,
        ]);

        $links = $this->apiClient->companies()->getLinks($company);
        $leadIds = [];
        $contactIds = [];
        foreach ($links as $link) {
            if ($link->to_entity_type === 'leads') {
                $leadIds[] = (int) $link->to_entity_id;
            } elseif ($link->to_entity_type === 'contacts') {
                $contactIds[] = (int) $link->to_entity_id;
            }
        }
        return [
            array_values(array_unique($leadIds)),
            array_values(array_unique($contactIds)),
        ];
    }
}
