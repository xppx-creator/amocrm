<?php

namespace App\Services;

use AmoCRM\Client\AmoCRMApiClient;
use App\Helpers\AmoCRMClientHelper;
use App\Jobs\Company\SyncCompanyByPostcodeJob;
use App\Jobs\Postcode\PostcodeRangeRelationsJob;
use App\Models\Company;
use App\Models\Postcode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PostcodeService
{
    protected AmoCRMApiClient $apiClient;

    public function __construct(AmoCRMClientHelper $amoClient) {

        $this->apiClient = $amoClient->connect();
    }

    public function handle(array $item): Postcode
    {
        Log::info('Хук попадает в PostcodeService');
        $amocrmId = (int)data_get($item, 'id');
        $customFields = data_get($item, 'custom_fields') ?? [];
        $fromId = (int)$this->getCustomFieldValue($customFields, 'Диапазон от');
        $toId = (int)$this->getCustomFieldValue($customFields, 'Диапазон до');
        $responsibleId = $this->getResponsibleIdByName($customFields, 'Ответственный');
        $postcode = Postcode::firstOrNew(['amocrm_id' => $amocrmId]);
        $changed = $postcode->from !== $fromId || $postcode->to !== $toId || $postcode->responsible_id !== $responsibleId;
        $postcode->from = $fromId;
        $postcode->to = $toId;
        $postcode->responsible_id = $responsibleId;
        $postcode->last_sync_at = now();
        $postcode->save();
        Log::info('Статус: ', [
            'changed' => $changed,
        ]);
        if ($changed) {
            Log::info('Изменения в postcode', [
                'changed' => $changed,
            ]);
            if($responsibleId) {
                Company::query()
                    ->whereBetween('postcode', [$fromId, $toId])
                    ->where('is_special_responsible', false)
                    ->update(['responsible_id' => $responsibleId]);
                SyncCompanyByPostcodeJob::dispatch($fromId, $toId)->onQueue('companies-update');
                PostcodeRangeRelationsJob::dispatch($fromId, $toId, $responsibleId)->onQueue('postcode-update');
            } else {
                Log::info('Ответственный не найден', [
                    'Ответственный' => $responsibleId,
                ]);
            }
        }
        return $postcode;
    }
    protected function getResponsibleIdByName(array $fields, string $fieldName): ?int
    {
        foreach ($fields as $field) {
            if (data_get($field, 'name') !== $fieldName) {
                continue;
            }
            $value = data_get($field, 'values.0.value');
            if (!$value) {
                return null;
            }
            $name = mb_strtolower(trim((string)$value));
            $map = Cache::remember('amocrm_users_map', now()->addMinutes(10), function () {
                $users = $this->apiClient->users()->get();
                $result = [];
                foreach ($users as $user) {
                    $result[mb_strtolower(trim($user->getName()))] = (int)$user->getId();
                }
                return $result;
            });
            return data_get($map, $name)?? null;
        }
        return null;
    }

    protected function getCustomFieldValue(array $fields, string $fieldName)
    {
        foreach ($fields as $field) {
            if (data_get($field, 'name') === $fieldName) {
                return data_get($field, 'values.0.value');
            }
        }
        return null;
    }
}
