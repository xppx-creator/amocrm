<?php

namespace App\Jobs\Postcode;

use App\Jobs\Company\CompanyRelationsJob;
use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class PostcodeRangeRelationsJob implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Dispatchable, Queueable, InteractsWithQueue, SerializesModels;

    public function __construct(public int $from, public int $to, public int $responsibleId) {}

    public function uniqueId(): string
    {
        return "{$this->from}:{$this->to}:{$this->responsibleId}";
    }
    public function handle(): void
    {
        Log::withContext([
            'job' => self::class,
            'from' => $this->from,
            'to' => $this->to,
            'responsible_id' => $this->responsibleId,
        ]);
        Log::info('Cтарт');
        Company::query()
            ->whereBetween('postcode', [$this->from, $this->to])
            ->where('is_special_responsible', false)
            ->select(['amocrm_id', 'responsible_id'])
            ->chunk(100, function ($companies) {
                foreach ($companies as $company) {
                    $amocrmId = (int) $company->amocrm_id;
                    $syncKey = "amocrm:sync:company:{$amocrmId}";
                    cache()->put($syncKey, 1, now()->addSeconds(90));
                    CompanyRelationsJob::dispatch($amocrmId, (int) $company->responsible_id)->onQueue('all-update');
                }
            });
        Log::info('Завершён');
    }
}
