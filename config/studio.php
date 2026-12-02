<?php

return [
    'python' => env('ADS_PYTHON', base_path('.venv/bin/python')),
    'elevenlabs_key' => env('ELEVENLABS_API_KEY'),
    'elevenlabs_model' => env('ELEVENLABS_MODEL', 'eleven_multilingual_v2'),
    // Each workflow has a fixed voice; map slug to ElevenLabs voice ID in this JSON object.
    'voices' => json_decode(env('ADS_VOICE_IDS', '{}'), true) ?: [],
    'models' => [
        'anthropic' => env('ANTHROPIC_MODEL', ''),
        'openai' => env('OPENAI_MODEL', ''),
        'grok' => env('XAI_MODEL', ''),
    ],
    'small_models' => [
        'anthropic' => env('ANTHROPIC_SMALL_MODEL', env('ANTHROPIC_MODEL', '')),
        'openai' => env('OPENAI_SMALL_MODEL', env('OPENAI_MODEL', '')),
        'grok' => env('XAI_SMALL_MODEL', env('XAI_MODEL', '')),
    ],
];
