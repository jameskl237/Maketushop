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

    'cinetpay' => [
        // Back-office CinetPay > Intégration. api_password est indispensable :
        // l'API v1 s'authentifie en OAuth, pas avec la seule clé.
        'api_key' => env('CINETPAY_API_KEY'),
        'api_password' => env('CINETPAY_API_PASSWORD'),
        'site_id' => env('CINETPAY_SITE_ID'),
        'secret_key' => env('CINETPAY_SECRET_KEY'),
        // Pays du compte marchand CinetPay : détermine l'indicatif ajouté aux
        // numéros locaux et la devise. Cameroun = CM / XAF (FCFA CEMAC).
        'country' => env('CINETPAY_COUNTRY', 'CM'),
        'currency' => env('CINETPAY_CURRENCY', 'XAF'),

        // Production (clé sk_live_) : https://api.cinetpay.co
        // Sandbox    (clé sk_test_) : https://api.cinetpay.net
        // Laisser vide pour la déduire du préfixe de la clé. Sans /v1.
        'base_url' => env('CINETPAY_API_URL', env('CINETPAY_BASE_URL')),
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
