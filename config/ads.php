<?php

return [
    'local_auto_login_enabled' => (bool) env('ADS_LOCAL_AUTO_LOGIN', false),
    'generation_enabled' => (bool) env('ADS_GENERATION_ENABLED', false),
    'queue' => 'ads-studio',
    // Deliberately empty until approved workflow handlers and provider adapters exist.
    'handlers' => [],
    'providers' => [
        'openai' => ['name' => 'OpenAI', 'key' => env('OPENAI_API_KEY'), 'model' => env('OPENAI_MODEL'), 'billing_project' => env('OPENAI_BILLING_PROJECT')],
        'grok' => ['name' => 'Grok', 'key' => env('XAI_API_KEY'), 'model' => env('XAI_MODEL'), 'billing_project' => env('XAI_BILLING_PROJECT')],
        'anthropic' => ['name' => 'Anthropic', 'key' => env('ANTHROPIC_API_KEY'), 'model' => env('ANTHROPIC_MODEL'), 'billing_project' => env('ANTHROPIC_BILLING_PROJECT')],
    ],
];
