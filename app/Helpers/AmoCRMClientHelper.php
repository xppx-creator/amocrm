<?php

namespace App\Helpers;

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Client\LongLivedAccessToken;

class AmoCRMClientHelper
{
    public function connect(): AmoCRMApiClient
    {

        $domain = config('auth.amocrm.base_domain');
        $accessToken = config('auth.amocrm.access_token');
        $apiClient = new AmoCRMApiClient();
        // Используется долгосрочный токен
        $longLivedAccessToken = new LongLivedAccessToken($accessToken);
        $apiClient->setAccessToken($longLivedAccessToken)
            ->setAccountBaseDomain($domain);
        return $apiClient;
    }
}

