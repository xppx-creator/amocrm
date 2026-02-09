<?php

namespace App\Console\Commands;

use App\Helpers\AmoCRMClientHelper;
use App\Jobs\Postcode\SyncPostcodeJob;
use Illuminate\Console\Command;
use AmoCRM\Exceptions\AmoCRMApiException;
use AmoCRM\Models\CatalogElementModel;
use AmoCRM\Models\CustomFieldsValues\NumericCustomFieldValuesModel;
use AmoCRM\Collections\CustomFieldsValuesCollection;
use AmoCRM\Models\CustomFieldsValues\ValueModels\NumericCustomFieldValueModel;
use AmoCRM\Models\CustomFieldsValues\ValueCollections\NumericCustomFieldValueCollection;
use AmoCRM\Models\CustomFieldsValues\TextCustomFieldValuesModel;
use AmoCRM\Models\CustomFieldsValues\ValueCollections\TextCustomFieldValueCollection;
use AmoCRM\Models\CustomFieldsValues\ValueModels\TextCustomFieldValueModel;
use AmoCRM\Helpers\EntityTypesInterface;
class TestPostcodeJobCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'amo:postcode';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Тестовая команда для проверки синхронизации Индексов и работы SyncPostcodeJob';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(AmoCRMClientHelper $amoClient): int
    {
        $apiClient = $amoClient->connect();
        $catalog = $apiClient->catalogs()->get()->getBy('name', 'Индексы');
        $catalogId = (int) $catalog->getId();
        $fields = $apiClient->customFields(EntityTypesInterface::CATALOGS . ':' . $catalogId)->get();
        $fieldIds = $this->mapFieldsByName($fields);
        $element = (new CatalogElementModel())->setName('Тест')
            ->setCustomFieldsValues($this->buildCustomFieldsValues($fieldIds['Диапазон от'], $fieldIds['Диапазон до'], $fieldIds['Ответственный']));
        $created = $apiClient->catalogElements($catalogId)->addOne($element);
        // Подставить значения
        $valueFrom = 222223;
        $valueTo = 500000;
        $valueResposible = 'Менеджер2';

        SyncPostcodeJob::dispatch([$created->getId(),$catalogId])->onQueue('postcode-update');
        return self::SUCCESS;

    }
    protected function mapFieldsByName(iterable $fields): array
    {
        $map = [];
        foreach ($fields as $field) {
            $map[$field->getName()] = (int) $field->getId();
        }
        return $map;
    }
    protected function buildCustomFieldsValues($fromId, $toId, $responsibleId, $valueFrom, $valueTo, $valueResposible)
    {
        return (new CustomFieldsValuesCollection())
            ->add(
                (new NumericCustomFieldValuesModel())
                    ->setFieldId($fromId)
                    ->setValues(
                        (new NumericCustomFieldValueCollection())
                            ->add((new NumericCustomFieldValueModel())->setValue($valueFrom))
                    )
            )
            ->add(
                (new NumericCustomFieldValuesModel())
                    ->setFieldId($toId)
                    ->setValues(
                        (new NumericCustomFieldValueCollection())
                            ->add((new NumericCustomFieldValueModel())->setValue($valueTo))
                    )
            )
            ->add(
                (new TextCustomFieldValuesModel())
                    ->setFieldId($responsibleId)
                    ->setValues(
                        (new TextCustomFieldValueCollection())
                            ->add((new TextCustomFieldValueModel())->setValue($valueResposible))
                    )
            );
    }
}
