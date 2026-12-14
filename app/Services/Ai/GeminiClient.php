<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client minimal de l'API Google Gemini (generateContent).
 *
 * Un seul appel couvre le texte, les images et l'audio : chaque pièce jointe est
 * envoyée en base64 dans la requête (limite Google : 20 Mo par requête).
 * La réponse est contrainte par un schéma JSON, donc directement exploitable.
 */
class GeminiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * @param  string  $system  consignes générales (rôle, règles)
     * @param  string  $prompt  la demande précise
     * @param  array<int, array{mime: string, data: string}>  $attachments  fichiers bruts (non encodés)
     * @param  array  $schema  schéma de la réponse (format OpenAPI de Gemini)
     * @return array<string, mixed>
     */
    public function generateJson(string $system, string $prompt, array $attachments, array $schema): array
    {
        if (! $this->isConfigured()) {
            throw AiUnavailable::notConfigured();
        }

        $parts = [['text' => $prompt]];
        foreach ($attachments as $attachment) {
            $parts[] = ['inline_data' => [
                'mime_type' => $attachment['mime'],
                'data' => base64_encode($attachment['data']),
            ]];
        }

        $payload = [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => [
                'temperature' => 0.4,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ],
        ];

        // Modèle principal, puis les modèles de secours tant qu'il reste du temps.
        $models = array_values(array_unique(array_filter([
            config('services.gemini.model'),
            ...(array) config('services.gemini.fallback_models', []),
        ])));
        $deadline = microtime(true) + (int) config('services.gemini.total_timeout', 40);
        $response = null;
        $busy = false;

        foreach ($models as $model) {
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 3) {
                break;
            }

            $response = $this->call($model, $payload, min($remaining, (int) config('services.gemini.timeout')));

            // Saturé, retiré, en panne ou trop lent : on passe au modèle suivant.
            if ($response === null || in_array($response->status(), [404, 500, 503, 504], true)) {
                $busy = $busy || $response === null || in_array($response->status(), [503, 504], true);
                $response = null;

                continue;
            }

            break;
        }

        if ($response === null) {
            throw $busy ? AiUnavailable::busy() : AiUnavailable::failed();
        }

        if ($response->status() === 429) {
            throw AiUnavailable::quotaExceeded();
        }

        if ($response->failed()) {
            throw AiUnavailable::failed();
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->pluck('text')
            ->filter()
            ->implode('');

        $decoded = json_decode($this->stripCodeFence($text), true);

        if (! is_array($decoded)) {
            Log::warning('Réponse Gemini illisible', [
                'finish_reason' => $response->json('candidates.0.finishReason'),
            ]);

            throw AiUnavailable::failed();
        }

        return $decoded;
    }

    private function stripCodeFence(string $text): string
    {
        $text = trim($text);

        if (str_starts_with($text, '```')) {
            $text = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text) ?? $text;
        }

        return $text;
    }

    /** Un appel à un modèle ; null si Google est injoignable. */
    private function call(string $model, array $payload, int $timeout): ?Response
    {
        $url = rtrim((string) config('services.gemini.base_url'), '/').'/models/'.$model.':generateContent';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.api_key')])
                ->timeout($timeout)
                ->acceptJson()
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::warning('Gemini injoignable', ['model' => $model, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            // Jamais la clé dans les logs : seulement le modèle, le statut et le message de Google.
            Log::warning('Gemini a refusé la requête', [
                'model' => $model,
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);
        }

        return $response;
    }
}
