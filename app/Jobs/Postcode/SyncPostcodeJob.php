<?php

namespace App\Jobs\Postcode;

use App\Helpers\AmoCRMClientHelper;
use App\Models\Postcode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncPostcodeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private array $payload) {}

    public function handle(AmoCRMClientHelper $amoClient): void
    {
        $apiClient = $amoClient->connect();
        $amocrmId = (int) data_get($this->payload, 'id');
        $customFields = data_get($this->payload, 'custom_fields', []);
        $from = (int) $this->getCustomFieldValue($customFields, 'Диапазон от');
        $to = (int) $this->getCustomFieldValue($customFields, 'Диапазон до');

        $responsibleName = $this->getCustomFieldValue($customFields, 'Ответственный');
        $responsibleId = $this->resolveResponsibleId($apiClient, $responsibleName);

        $postcode = Postcode::updateOrCreate(
            ['amocrm_id' => $amocrmId],
            [
                'from' => $from,
                'to' => $to,
                'responsible_id' => $responsibleId,
                'last_sync_at' => now(),
            ]
        );

        Log::info('Postcode saved', [
            'amocrm_id' => $postcode->amocrm_id,
            'from' => $postcode->from,
            'to' => $postcode->to,
            'responsible_id' => $postcode->responsible_id,
        ]);
    }

    protected function getCustomFieldValue(array $fields, string $fieldName): ?string
    {
        foreach ($fields as $field) {
            if (data_get($field, 'name') === $fieldName) {
                return $field['values'][0]['value'] ?? null;
            }
        }
        return null;
    }

    protected function resolveResponsibleId($apiClient, ?string $responsibleName): ?int
    {
        $name = mb_strtolower(trim((string) $responsibleName));
        if ($name === '') {
            return null;
        }

        $users = $apiClient->users()->get();

        foreach ($users as $user) {
            if (mb_strtolower(trim($user->getName())) === $name) {
                return (int) $user->getId();
            }
        }
        return null;
    }
}
