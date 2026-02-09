<?php

namespace App\Jobs\Tasks;

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Collections\TasksCollection;
use AmoCRM\Exceptions\AmoCRMApiNoContentException;
use AmoCRM\Filters\TasksFilter;
use App\Helpers\AmoCRMClientHelper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncAmoTasksJob implements ShouldQueue
{
    use Queueable, Dispatchable, SerializesModels, InteractsWithQueue;
    public function __construct(public int   $responsibleId, public int   $companyId, public array $leadIds, public array $contactIds){}

    public function handle(AmoCRMClientHelper $amoHelper): void
    {
        $apiClient = $amoHelper->connect();
        Log::info('SyncAmoTasksJob старт');

        $this->updateTaskByEntity($apiClient, 'companies', [$this->companyId]);
        $this->updateTaskByEntity($apiClient, 'leads', $this->leadIds);
        $this->updateTaskByEntity($apiClient, 'contacts', $this->contactIds);

        Log::info("Все задачи компании обновлены успешно", [
            'company_id' => $this->companyId,
            ]);
    }
    public function updateTaskByEntity(AmoCRMApiClient $apiClient, string $entityType, array $entityIds): void
    {
        if (empty($entityIds)) {
            return;
        }
        foreach (array_chunk($entityIds, 200) as $chunkIds) {
            $page = 1;
            do {
                $taskFilter = (new TasksFilter())->setEntityType($entityType)->setEntityIds($chunkIds)->setIsCompleted(false);
                if (method_exists($taskFilter, 'setPage')) {
                    $taskFilter->setPage($page);
                }
                if (method_exists($taskFilter, 'setLimit')) {
                    $taskFilter->setLimit(250);
                }
                try {
                    $taskCollection = $apiClient->tasks()->get($taskFilter);
                } catch (AmoCRMApiNoContentException $e) {
                    break;
                } catch (\Throwable $e) {
                    Log::warning('Ошибка получения коллекции задач', [
                        'error' => $e->getMessage(),
                    ]);
                    throw $e;
                }
                if (!$taskCollection || $taskCollection->count() === 0) {
                    break;
                }
                $models = [];
                foreach ($taskCollection as $task) {
                    $task->setResponsibleUserId($this->responsibleId);
                    $models[] = $task;
                }
                foreach (array_chunk($models, 200) as $chunkModels) {
                    $chunkCollection = new TasksCollection();
                    foreach ($chunkModels as $model) {
                        $chunkCollection->add($model);
                    }
                    try {
                        if ($chunkCollection->count() > 0) {
                            $apiClient->tasks()->update($chunkCollection);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Ошибка обновления задач', [
                            'entity' => $entityType,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                $hasNext = method_exists($taskCollection, 'getNextPageLink') ? (bool)$taskCollection->getNextPageLink() : false;
                $page++;
            } while ($hasNext);
        }
    }
}
