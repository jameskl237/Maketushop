<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * L'IA n'a pas pu répondre : clé absente, quota gratuit épuisé, panne ou réponse illisible.
 * Le message est traduit et peut être montré tel quel au vendeur.
 */
class AiUnavailable extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self(__('ai.errors.not_configured'), 503);
    }

    public static function quotaExceeded(): self
    {
        return new self(__('ai.errors.quota'), 429);
    }

    public static function busy(): self
    {
        return new self(__('ai.errors.busy'), 503);
    }

    public static function failed(): self
    {
        return new self(__('ai.errors.failed'), 502);
    }
}
