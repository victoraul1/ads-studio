<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ModelCatalog
{
    /** @return array{models: list<array{id: string, name: string}>, message: string} */
    public function forProvider(string $provider): array
    {
        $endpoint = match ($provider) {
            'openai' => 'https://api.openai.com/v1/models',
            'anthropic' => 'https://api.anthropic.com/v1/models',
            'grok' => 'https://api.x.ai/v1/language-models',
            default => null,
        };
        if ($endpoint === null) {
            return $this->unavailable('Unsupported provider.');
        }
        $key = config('ads.providers.'.$provider.'.key');
        if (! is_string($key) || trim($key) === '') {
            return $this->unavailable('API key is not configured on this server. You can enter a model ID manually.');
        }
        $cacheKey = 'studio-model-catalog:v2:'.$provider.':'.hash('sha256', $key);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $request = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();
        $request = $provider === 'anthropic'
            ? $request->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            : $request->withToken($key);
        $models = [];
        $cursor = null;
        try {
            for ($page = 0; $page < 5; $page++) {
                $query = $provider === 'anthropic' ? array_filter(['limit' => 1000, 'after_id' => $cursor]) : [];
                $response = $request->get($endpoint, $query);
                $rows = $response->json($provider === 'grok' ? 'models' : 'data');
                if (! $response->successful() || ! is_array($rows)) {
                    $result = $this->unavailable('Unable to load models. Check the API key and its model-list permissions, or enter a model ID manually.');
                    Cache::put($cacheKey, $result, 30);

                    return $result;
                }
                foreach ($rows as $row) {
                    $id = is_array($row) ? ($row['id'] ?? null) : null;
                    if (! is_string($id) || ! preg_match('/^[a-zA-Z0-9._:\/-]{1,120}$/D', $id)) {
                        continue;
                    }
                    if ($provider === 'openai' && (! preg_match('/^(gpt-|chatgpt-|o[0-9]|ft:)/', $id) || preg_match('/audio|realtime|transcribe|tts|image|search|deep-research|codex|instruct|^gpt-(3\.5|4(?:-|$)|live)|^chatgpt-|^o1-(mini|preview)/', $id))) {
                        continue;
                    }
                    if ($provider === 'grok' && preg_match('/multi-agent|build/', $id)) {
                        continue;
                    }
                    $name = $row['display_name'] ?? $id;
                    $models[$id] = ['id' => $id, 'name' => is_string($name) ? mb_substr($name, 0, 160) : $id];
                }
                if ($provider !== 'anthropic' || ! $response->json('has_more')) {
                    break;
                }
                $next = $response->json('last_id');
                if (! is_string($next) || $next === $cursor || $page === 4) {
                    return $this->unavailable('The model catalog is incomplete. Please enter a model ID manually or try again later.');
                }
                $cursor = $next;
            }
        } catch (ConnectionException) {
            return $this->unavailable('The provider did not respond. Reload to retry, or enter a model ID manually.');
        }
        ksort($models, SORT_NATURAL | SORT_FLAG_CASE);
        $result = ['models' => array_values($models), 'message' => $models === []
            ? 'No text models were returned. You can enter a model ID manually.'
            : 'Choose a text model. Availability and billing are checked by the provider when generation runs.'];
        Cache::put($cacheKey, $result, 300);

        return $result;
    }

    /** @return array{models: list<array{id: string, name: string}>, message: string} */
    private function unavailable(string $message): array
    {
        return ['models' => [], 'message' => $message];
    }
}
