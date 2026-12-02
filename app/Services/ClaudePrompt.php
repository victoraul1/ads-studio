<?php

namespace App\Services;

class ClaudePrompt
{
    /** @param array<string, mixed> $deliverable
     * @return array<string, mixed>
     */
    public function forChat(array $deliverable): array
    {
        $prompt = $deliverable['prompt'] ?? '';
        foreach ($deliverable['assets'] ?? [] as $asset) {
            $name = basename(str_replace('\\', '/', $asset['name'] ?? 'attachment'));
            foreach (['url', 'path', 'file_path', 'local_path'] as $key) {
                if (! empty($asset[$key]) && is_string($asset[$key])) {
                    $prompt = str_replace([$asset[$key], str_replace('/', '\\/', $asset[$key])], $name, $prompt);
                }
            }
        }
        $deliverable = $this->withoutLocations($deliverable);
        if (isset($deliverable['assets'])) {
            $manifest = json_encode($deliverable['assets'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $prompt = preg_replace_callback('/Asset manifest:\\n.*?(?=\\nTimed storyboard:)/s', fn (): string => "Asset manifest:\n".$manifest, $prompt);
        }
        $instruction = 'ATTACHMENTS IN THIS CHAT: I am attaching the audio, product images, character PNGs and actual footage directly in this conversation. Identify them by filename in the manifest; asset numbers are labels only, not paths. Do not try to access the Ads Studio server or assume a folder structure. If an attachment is missing, ask me to attach it. Follow the configured animation and typography below; a separate style-reference video is not required when the workflow default is selected.';
        if (! str_contains($prompt, 'ATTACHMENTS IN THIS CHAT:')) {
            $prompt = $instruction."\n\n".$prompt;
        }
        $deliverable['prompt'] = $prompt;

        return $deliverable;
    }

    /** @param array<string|int, mixed> $value
     * @return array<string|int, mixed>
     */
    private function withoutLocations(array $value): array
    {
        foreach ($value as $key => $item) {
            if (in_array($key, ['url', 'path', 'file_path', 'local_path'], true)) {
                unset($value[$key]);
            } elseif (is_array($item)) {
                $value[$key] = $this->withoutLocations($item);
            }
        }

        return $value;
    }
}
