<?php

namespace App\Jobs\Contacts;

use AmoCRM\Collections\ContactsCollection;
use AmoCRM\Exceptions\AmoCRMApiException;
use AmoCRM\Models\ContactModel;
use App\Helpers\AmoCRMClientHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncContactsJob implements ShouldQueue
{
    use Queueable, Dispatchable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $responsibleId, public array $contactIds) {}

    /**
     * Execute the job.
     */
    public function handle(AmoCRMClientHelper $amoHelper): void
    {
        Log::info('SyncContactsJob start');
        $apiClient = $amoHelper->connect();
        if (empty($this->contactIds)) {
            Log::info('Нет контактов для обновления', [
                'company_id' => $this->companyId ?? null
            ]);
            return;
        }
        $ids = collect($this->contactIds)->map(fn($id) => (int)$id)->filter(fn($id) => is_numeric($id) && $id > 0);
        if ($ids->isEmpty()) {
            return;
        }
        $models = $ids->map(function ($id) {
            $contact = new ContactModel;
            $contact->setId($id);
            $contact->setResponsibleUserId($this->responsibleId);
            return $contact;
        });
        try {
            $models->chunk(200)->each(function ($chunkModels) use ($apiClient) {
                $amoCollection = new ContactsCollection();
                $chunkModels->each(function (ContactModel $model) use ($amoCollection) {
                    $amoCollection->add($model);
                });
                if ($amoCollection->count() > 0) {
                    $apiClient->contacts()->update($amoCollection);
                }
            });
        } catch (AmoCRMApiException $e) {
            Log::error('SyncContactsJob: ошибка ', [
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
            ]);
            throw $e;
        }
        Log::info('Контакты обновлены', [
            'count' => $ids->count(),
        ]);
    }
}

