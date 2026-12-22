<?php

namespace App\Features\LegacyImports\Services;

use App\Features\LegacyImports\Exceptions\LegacySiacApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class LegacySiacClient
{
    private const MAX_PAGE_LIMIT = 100;

    private const MAX_METADATA_PAGES = 200;

    private const METADATA_PAGE_DELAY_MICROSECONDS = 120_000;

    private string $baseUrl;

    private string $username;

    private string $password;

    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = trim((string) config('services.legacy_siac.base_url', ''));
        $this->username = (string) config('services.legacy_siac.username', '');
        $this->password = (string) config('services.legacy_siac.password', '');
        $this->timeout = max(5, (int) config('services.legacy_siac.timeout', 30));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->username !== '' && $this->password !== '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSystemUnits(): array
    {
        return $this->fetchAllPages('SystemUnitApi', 'listAll');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listSystems(int $systemUnitId): array
    {
        return $this->fetchAllPages('SystemApi', 'listAll', [
            'system_unit_id' => $systemUnitId,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listParameters(int $systemUnitId): array
    {
        return $this->fetchAllPages('ParameterApi', 'listAll', [
            'system_unit_id' => $systemUnitId,
        ]);
    }

    /**
     * Fetch a single paginated slice of parameter values from the legacy API.
     *
     * @return array{
     *     page: int,
     *     limit: int,
     *     total_items: int,
     *     total_pages: int,
     *     data: list<array<string, mixed>>,
     * }
     */
    public function fetchParameterValuesPage(
        string $dateFrom,
        string $dateTo,
        int $page = 1,
        int $limit = self::MAX_PAGE_LIMIT,
        string $dateField = 'date',
        ?string $parameterId = null,
    ): array {
        $safePage = max(1, $page);
        $safeLimit = max(1, min($limit, self::MAX_PAGE_LIMIT));

        $query = [
            'page' => $safePage,
            'limit' => $safeLimit,
        ];

        if ($dateField === 'created_at') {
            $query['created_at_from'] = $dateFrom;
            $query['created_at_to'] = $dateTo;
        } else {
            $query['date_from'] = $dateFrom;
            $query['date_to'] = $dateTo;
        }

        if ($parameterId !== null && $parameterId !== '') {
            $query['parameter_id'] = $parameterId;
        }

        return $this->requestPage('ParameterValueApi', 'listAll', $query);
    }

    /**
     * @param  array<string, scalar>  $filters
     * @return list<array<string, mixed>>
     */
    private function fetchAllPages(string $endpoint, string $function, array $filters = []): array
    {
        $items = [];
        $page = 1;

        do {
            if ($page > 1 && ! app()->runningUnitTests()) {
                usleep(self::METADATA_PAGE_DELAY_MICROSECONDS);
            }

            $response = $this->requestPage($endpoint, $function, [
                ...$filters,
                'page' => $page,
                'limit' => self::MAX_PAGE_LIMIT,
            ]);

            foreach ($response['data'] as $row) {
                $items[] = $row;
            }

            $totalPages = $response['total_pages'];
            $page++;
        } while ($page <= $totalPages && $page <= self::MAX_METADATA_PAGES);

        return $items;
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array{
     *     page: int,
     *     limit: int,
     *     total_items: int,
     *     total_pages: int,
     *     data: list<array<string, mixed>>,
     * }
     */
    private function requestPage(string $endpoint, string $function, array $params = []): array
    {
        if (! $this->isConfigured()) {
            throw new LegacySiacApiException(
                'A API do sIAc legado não está configurada. Defina LEGACY_SIAC_API_URL, LEGACY_SIAC_API_USERNAME e LEGACY_SIAC_API_PASSWORD no .env.',
            );
        }

        $query = [
            'endpoint' => $endpoint,
            'function' => $function,
            ...$params,
        ];

        try {
            $response = $this->httpClient()->get($this->endpointUrl(), $query);
        } catch (ConnectionException $exception) {
            throw new LegacySiacApiException(
                'Não foi possível conectar à API do sIAc legado: '.$exception->getMessage(),
                0,
                $exception,
            );
        }

        if ($response->status() === 401) {
            throw new LegacySiacApiException('Falha de autenticação (401) na API do sIAc legado. Verifique usuário e senha configurados.');
        }

        if ($response->status() === 404) {
            throw new LegacySiacApiException("Endpoint {$endpoint} não encontrado (404) na API do sIAc legado.");
        }

        if (! $response->successful()) {
            $errorDetail = $response->json('error') ?? $response->json('message');
            $suffix = is_string($errorDetail) && $errorDetail !== '' ? " ({$errorDetail})" : '';

            throw new LegacySiacApiException("Erro HTTP {$response->status()} ao consultar {$endpoint} no sIAc legado{$suffix}.");
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new LegacySiacApiException("Resposta inválida (não JSON) recebida de {$endpoint} no sIAc legado.");
        }

        if (isset($payload['error'])) {
            $message = is_string($payload['error']) ? $payload['error'] : 'Erro retornado pela API legada.';
            throw new LegacySiacApiException("Erro na API do sIAc legado ({$endpoint}): {$message}");
        }

        $rawRows = isset($payload['data']) && is_array($payload['data']) ? array_values($payload['data']) : [];
        $rows = [];
        foreach ($rawRows as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        $page = isset($payload['page']) ? max(1, (int) $payload['page']) : max(1, (int) ($params['page'] ?? 1));
        $limit = isset($payload['limit']) ? max(1, (int) $payload['limit']) : self::MAX_PAGE_LIMIT;
        $totalItems = isset($payload['total_items']) ? max(0, (int) $payload['total_items']) : count($rows);
        $totalPages = isset($payload['total_pages'])
            ? max(0, (int) $payload['total_pages'])
            : ($totalItems > 0 ? (int) ceil($totalItems / $limit) : 0);

        return [
            'page' => $page,
            'limit' => $limit,
            'total_items' => $totalItems,
            'total_pages' => $totalPages,
            'data' => $rows,
        ];
    }

    private function httpClient(): PendingRequest
    {
        return Http::withBasicAuth($this->username, $this->password)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($this->timeout)
            ->retry([250, 750], throw: false);
    }

    private function endpointUrl(): string
    {
        $trimmed = rtrim($this->baseUrl, '/');

        if (str_ends_with(strtolower($trimmed), '.php')) {
            return $trimmed;
        }

        return "{$trimmed}/apiv1.php";
    }
}
