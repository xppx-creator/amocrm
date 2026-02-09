<?php

namespace App\Console\Commands;

use App\Helpers\AmoCRMClientHelper;
use Illuminate\Console\Command;
use AmoCRM\Models\CompanyModel;
use Illuminate\Support\Facades\Log;
use App\Models\Company;
use AmoCRM\Collections\CompaniesCollection;
use AmoCRM\Filters\CompaniesFilter;

class TestCompaniesJobCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'amo:сompany';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Тестовая команда для проверки компаний на аккаунте и синхронизации с БД';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(AmoCRMClientHelper $amoClient): int
    {
        $apiClient = $amoClient->connect();
        try {
            $companies = $this->getAllCompanies($apiClient);
            $saved = $this->saveCompanies($companies);
            Log::info('Компании', [
                'company' => $companies->count(),
            ]);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Ошибка ', [
                'message' => $e->getMessage(),
            ]);
            return self::FAILURE;
        }
    }

    public function getAllCompanies($apiClient, int $limit = 250): CompaniesCollection
    {
        $result = new CompaniesCollection();
        $page = 1;

        while (true) {
            $filter = new CompaniesFilter();
            $filter->setPage($page);
            $filter->setLimit($limit);
            $chunk = $apiClient->companies()->get($filter, ['custom_fields_values']);
            if ($chunk->count() === 0) {
                break;
            }
            $result->merge($chunk);

            if ($chunk->count() < $limit) {
                break;
            }
            $page++;
        }
        return $result;
    }

    public function saveCompanies(CompaniesCollection $companies): int
    {
        $saved = 0;
        foreach ($companies as $amoCompany) {
            $amocrmId = (int) $amoCompany->getId();
            $responsibleId = (int) $amoCompany->getResponsibleUserId();
            Company::updateOrCreate(
                ['amocrm_id' => $amocrmId],
                [
                    'responsible_id' => $responsibleId,
                    'last_sync_at' => now(),
                ]
            );
            $saved++;
        }
        return $saved;
    }
}
