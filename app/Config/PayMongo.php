<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class PayMongo extends BaseConfig
{
    public string $secretKey = '';
    public string $publicKey = '';
    public string $webhookSecret = '';
    public string $baseUrl   = 'https://api.paymongo.com/v1';
}
