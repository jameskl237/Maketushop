<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/auth/google/callback'),
    ],

    // Fapshi (Cameroun : MTN Mobile Money, Orange Money). Tableau de bord
    // Fapshi > Services > votre service de collecte : API User + API Key.
    // Le sandbox et le live ont des identifiants DIFFÉRENTS.
    'fapshi' => [
        'api_user' => env('FAPSHI_API_USER'),
        'api_key' => env('FAPSHI_API_KEY'),
        // sandbox -> https://sandbox.fapshi.com | live -> https://live.fapshi.com
        'mode' => env('FAPSHI_MODE', 'sandbox'),
        // Optionnel : force l'URL de l'API (sinon déduite de FAPSHI_MODE).
        'base_url' => env('FAPSHI_BASE_URL'),
        // Optionnel mais recommandé : secret webhook défini sur le tableau de
        // bord Fapshi, renvoyé tel quel dans l'en-tête x-wh-secret.
        'webhook_secret' => env('FAPSHI_WEBHOOK_SECRET'),
        'currency' => 'XAF',
        'timeout' => (int) env('FAPSHI_TIMEOUT', 30),
    ],

    // Remplissage intelligent des formulaires (texte, photo, voix).
    // Clé gratuite : https://aistudio.google.com/apikey
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // Modèle principal : Flash-Lite, rapide (~1 s) et multimodal (texte, photo, audio).
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        // Essayés dans l'ordre si le précédent est saturé (503), retiré (404) ou trop lent.
        // L'offre gratuite sature souvent un modèle à la fois : plusieurs secours évitent l'échec.
        'fallback_models' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'GEMINI_FALLBACK_MODELS',
            env('GEMINI_FALLBACK_MODEL', 'gemini-3-flash-preview,gemini-3.5-flash,gemini-flash-lite-latest')
        ))))),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        // Attente maximale par modèle, puis pour l'ensemble des essais (en secondes).
        'timeout' => (int) env('GEMINI_TIMEOUT', 15),
        'total_timeout' => (int) env('GEMINI_TOTAL_TIMEOUT', 40),
        // Garde-fous par utilisateur, pour rester dans le quota gratuit du projet Google.
        'per_minute' => (int) env('AI_FILL_PER_MINUTE', 6),
        'per_day' => (int) env('AI_FILL_PER_DAY', 60),
    ],

];
