<?php
declare(strict_types=1);

final class SmmWorldAdapter
{
    private const DEFAULT_URL = 'https://my.smmworld.org/api/v2';

    public function __construct(
        private array $config,
        private ?Closure $transport = null
    ) {}

    public function enabled(): bool
    {
        $cfg = $this->config['smmworld'] ?? [];
        return ($cfg['enabled'] ?? false) === true && $this->apiKey() !== '';
    }

    private function apiKey(): string
    {
        return trim((string) (getenv('AIR_SMMWORLD_API_KEY') ?: ($this->config['smmworld']['api_key'] ?? '')));
    }

    private function apiUrl(): string
    {
        return (string) ($this->config['smmworld']['api_url'] ?? self::DEFAULT_URL);
    }

    public function request(array $params): array
    {
        if (!$this->enabled() && $this->transport === null) {
            throw new AirError('SMM World integration is disabled.', 503);
        }

        $payload = array_merge(['key' => $this->apiKey()], $params);

        if ($this->transport !== null) {
            return ($this->transport)($this->apiUrl(), $payload);
        }

        $ch = curl_init($this->apiUrl());
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('SMM World transport error: ' . $err);
        }

        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON from SMM World (HTTP {$code})");
        }
        return $decoded;
    }

    public function balance(): array            { return $this->request(['action' => 'balance']); }
    public function services(): array           { return $this->request(['action' => 'services']); }
    public function add(array $data): array     { return $this->request(array_merge(['action' => 'add'], $data)); }
    public function status(string $id): array   { return $this->request(['action' => 'status', 'order' => $id]); }
    public function refill(string $id): array   { return $this->request(['action' => 'refill', 'order' => $id]); }
    public function cancel(array $ids): array
    {
        return $this->request(['action' => 'cancel', 'orders' => implode(',', array_slice($ids, 0, 100))]);
    }
}
