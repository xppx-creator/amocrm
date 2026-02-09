<?php

namespace App\Http\Controllers;

use App\Helpers\AmoCRMClientHelper;
use App\Models\Company;
use App\Models\Postcode;

class TestPostcodeController
{
    public function  handle()
    {
        // Тестовый контроллер при открытии '/' показывает данные(состояние, подключение) аккаунта
        $amoClient = (new AmoCRMClientHelper())->connect();
        try {
            $account = $amoClient->account()->getCurrent();
            return response()->json([
                'name' => $account->getName(),
                'connect' => true,
            ]);
            // В случае проблем с подключением, в Логах указывается сообщение об ошибке
        } catch (\AmoCRM\Exceptions\AmoCRMApiException $e) {
            return response()->json([
                'error' => true,
                'message' => $e->getMessage()
            ]);
        }
    }
}
