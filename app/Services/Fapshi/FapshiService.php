<?php

namespace App\Services\Fapshi;

use App\Models\WebhookLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Client Fapshi (https://docs.fapshi.com).
 *
 * Authentification : en-têtes apiuser + apikey sur chaque requête.
 * Flux utilisé : POST /initiate-pay (page de paiement hébergée par Fapshi,
 * MTN MoMo / Orange Money), puis GET /payment-status/{transId} pour
 * confirmer. Le webhook ne fait qu'annoncer un changement : seul
 * payment-status fait foi.
 *
 * Points de la doc à garder en tête :
 *  - pas d'idempotence : chaque appel à initiate-pay crée un nouveau lien ;
 *  - montant entier, minimum 100 XAF ;
 *  - un lien expire au bout de 24 h ; tant qu'il n'a pas expiré, un échec
 *    (FAILED) n'est pas définitif : le client peut réessayer sur le même lien ;
 *  - webhooks envoyés une seule fois, sans relance : d'où la commande
 *    fapshi:reconcile planifiée.
 */
class FapshiService
{
    public const SANDBOX_URL = 'https://sandbox.fapshi.com';
    public const LIVE_URL = 'https://live.fapshi.com';
    public const MIN_AMOUNT = 100;
    /** Tentatives quand la connexion à Fapshi ne s'établit pas. */
    private const CONNECT_ATTEMPTS = 3;

    private string $apiUser;
    private string $apiKey;
    private string $baseUrl;
    private string $currency;
    private int $timeout;

    public function __construct()
    {
        $this->apiUser = trim((string) config('services.fapshi.api_user', ''));
        $this->apiKey = trim((string) config('services.fapshi.api_key', ''));
        $this->currency = strtoupper((string) config('services.fapshi.currency', 'XAF'));
        $this->timeout = max(5, (int) config('services.fapshi.timeout', 30));

        $configured = rtrim(trim((string) config('services.fapshi.base_url', '')), '/');
        $this->baseUrl = $configured !== ''
            ? $configured
            : (strtolower((string) config('services.fapshi.mode', 'sandbox')) === 'live' ? self::LIVE_URL : self::SANDBOX_URL);
    }

    public function isConfigured(): bool
    {
        return $this->apiUser !== '' && $this->apiKey !== '';
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function isSandbox(): bool
    {
        return $this->baseUrl === self::SANDBOX_URL;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    /** Caractères autorisés par Fapshi pour externalId / userId : a-z A-Z 0-9 - _ */
    public function generateTransactionId(): string
    {
        return 'FAP-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(8));
    }

    public static function sanitizeId(string $value): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_-]/', '-', $value), 0, 100);
    }

    /**
     * Crée un lien de paiement.
     *
     * @param  array{amount:int, externalId:string, userId?:string, email?:string, redirectUrl?:string, message?:string}  $params
     * @return array{payment_url:string, trans_id:string, date_initiated:?string, raw:array}
     */
    public function initiatePay(array $params): array
    {
        $amount = (int) $params['amount'];

        if ($amount < self::MIN_AMOUNT) {
            throw new FapshiException('Montant minimum Fapshi : ' . self::MIN_AMOUNT . ' ' . $this->currency . '.');
        }

        $body = array_filter([
            'amount' => $amount,
            'externalId' => self::sanitizeId($params['externalId']),
            'userId' => isset($params['userId']) ? self::sanitizeId((string) $params['userId']) : null,
            'email' => filter_var($params['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null,
            'redirectUrl' => $params['redirectUrl'] ?? null,
            'message' => isset($params['message']) ? Str::limit((string) $params['message'], 250, '') : null,
        ], fn ($v) => $v !== null && $v !== '');

        // Pas de relance automatique : Fapshi n'est pas idempotent, une
        // relance aveugle créerait un second lien de paiement.
        $data = $this->request('post', '/initiate-pay', $body);

        if (empty($data['link']) || empty($data['transId'])) {
            throw new FapshiException('Réponse Fapshi inattendue : lien de paiement absent.', 200, $data);
        }

        Log::info('Fapshi.initiate_pay', [
            'external_id' => $body['externalId'],
            'trans_id' => $data['transId'],
            'amount' => $amount,
        ]);

        return [
            'payment_url' => $data['link'],
            'trans_id' => (string) $data['transId'],
            'date_initiated' => $data['dateInitiated'] ?? null,
            'raw' => $data,
        ];
    }

    /** Statut brut d'une transaction (CREATED, PENDING, SUCCESSFUL, FAILED, EXPIRED). */
    public function paymentStatus(string $transId): array
    {
        return $this->request('get', '/payment-status/' . rawurlencode($transId));
    }

    /**
     * Statut normalisé, au format attendu par PaymentFinalizer :
     * SUCCESS → payé ; EXPIRED → échec définitif ; sinon PENDING.
     */
    public function verifyPayment(string $transId): array
    {
        $data = $this->paymentStatus($transId);

        return self::normalize($data);
    }

    public static function normalize(array $data): array
    {
        $raw = strtoupper((string) ($data['status'] ?? ''));

        $status = match ($raw) {
            'SUCCESSFUL' => 'SUCCESS',
            'EXPIRED' => 'EXPIRED',
            // FAILED n'est pas définitif pour un lien : le client peut
            // réessayer sur la même page jusqu'à l'expiration (24 h).
            default => 'PENDING',
        };

        return [
            'verified' => $raw !== '',
            'status' => $status,
            'provider_status' => $raw,
            'transaction_id' => $data['transId'] ?? null,
            'external_id' => $data['externalId'] ?? null,
            'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
            'revenue' => isset($data['revenue']) ? (int) $data['revenue'] : null,
            'payment_method' => self::mediumLabel($data['medium'] ?? null),
            'financial_trans_id' => $data['financialTransId'] ?? null,
            'payer_name' => $data['payerName'] ?? null,
            'date_confirmed' => $data['dateConfirmed'] ?? null,
            'raw' => $data,
        ];
    }

    public static function mediumLabel(?string $medium): ?string
    {
        return match (strtolower((string) $medium)) {
            'mobile money' => 'MTN_MOMO',
            'orange money' => 'ORANGE_MONEY',
            '' => null,
            default => strtoupper(str_replace(' ', '_', (string) $medium)),
        };
    }

    /** Expire un lien de paiement (aucun paiement possible ensuite). */
    public function expirePay(string $transId): array
    {
        return $this->request('post', '/expire-pay', ['transId' => $transId]);
    }

    /** Transactions créées avec ce userId (rattrapage après une réponse perdue). */
    public function transactionsByUser(string $userId): array
    {
        return $this->request('get', '/transaction/' . rawurlencode(self::sanitizeId($userId)));
    }

    /** Solde du service (sert aussi de test d'authentification). */
    public function balance(): array
    {
        return $this->request('get', '/balance');
    }

    /**
     * Le secret webhook est une valeur statique (pas un HMAC) envoyée dans
     * l'en-tête x-wh-secret. Sans secret configuré, on accepte la requête :
     * le statut est de toute façon revérifié auprès de l'API.
     */
    public function webhookSecretIsValid(?string $header): bool
    {
        $secret = (string) config('services.fapshi.webhook_secret', '');

        if ($secret === '') {
            return true;
        }

        return is_string($header) && hash_equals($secret, $header);
    }

    public function logWebhook(array $headers, array $payload, ?string $transactionId = null): WebhookLog
    {
        unset($headers['x-wh-secret'], $headers['apikey']);

        return WebhookLog::create([
            'provider' => 'fapshi',
            'event' => 'payment-status',
            'transaction_id' => $transactionId,
            'status' => 'received',
            'headers' => $headers,
            'payload' => $payload,
            'ip_address' => request()->ip(),
        ]);
    }

    public function markWebhookProcessed(WebhookLog $log, ?string $error = null): void
    {
        $log->update([
            'status' => $error ? 'error' : 'processed',
            'error' => $error ? ['message' => $error] : null,
        ]);
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        if (!$this->isConfigured()) {
            throw new FapshiException('Fapshi non configuré : renseignez FAPSHI_API_USER et FAPSHI_API_KEY.');
        }

        $client = Http::baseUrl($this->baseUrl)
            ->withHeaders([
                'apiuser' => $this->apiUser,
                'apikey' => $this->apiKey,
            ])
            ->acceptJson()
            ->asJson()
            ->connectTimeout(min(10, $this->timeout))
            ->timeout($this->timeout);

        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                // Fapshi rejette les GET qui portent un corps.
                $response = $method === 'get' ? $client->get($path) : $client->post($path, $body ?? []);
                break;
            } catch (ConnectionException $e) {
                // On ne relance que si la requête n'a pas pu partir (connexion /
                // TLS non établie) : Fapshi n'étant pas idempotent, relancer une
                // requête déjà reçue pourrait créer un second lien de paiement.
                if ($attempts < self::CONNECT_ATTEMPTS && self::isConnectFailure($e)) {
                    usleep(500_000 * $attempts);
                    continue;
                }

                Log::error('Fapshi.connection_error', [
                    'path' => $path,
                    'attempts' => $attempts,
                    'error' => $e->getMessage(),
                ]);

                throw new FapshiException(
                    'Impossible de joindre Fapshi (' . $this->baseUrl . ') : vérifiez la connexion internet du serveur puis réessayez.'
                );
            }
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (!$response->successful()) {
            $message = (string) ($data['message'] ?? 'Erreur Fapshi (HTTP ' . $response->status() . ')');

            Log::warning('Fapshi.api_error', [
                'path' => preg_replace('#/payment-status/.*#', '/payment-status/*', $path),
                'http_status' => $response->status(),
                'message' => $message,
            ]);

            throw new FapshiException($message, $response->status(), $data);
        }

        return $data;
    }

    /** La requête n'a pas pu être envoyée (DNS, TCP ou poignée de main TLS). */
    private static function isConnectFailure(ConnectionException $e): bool
    {
        $message = $e->getMessage();

        foreach ([
            'cURL error 6:',  // résolution DNS
            'cURL error 7:',  // connexion refusée / impossible
            'cURL error 35:', // échec TLS
            'Connection timed out',
            'SSL connection timeout',
            'Resolving timed out',
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
