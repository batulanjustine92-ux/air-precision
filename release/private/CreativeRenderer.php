<?php
declare(strict_types=1);

/**
 * Purpose-limited integration for rendering approved text into a single
 * operator-configured Creatomate image template. This class does not store keys,
 * submit purchases, fetch arbitrary URLs, or grant execution authorization.
 */
final class AirCreativeRenderer
{
    private const BASE = 'https://api.creatomate.com/v2/renders';
    private const MAX_RESPONSE = 262144;
    private const MAX_COPY = 500;
    private const STATES = ['planned','waiting','transcribing','rendering','succeeded','failed'];
    private readonly array $settings;
    private readonly ?Closure $transport;

    public function __construct(array $config, ?callable $transport = null)
    {
        $this->settings = is_array($config['creatomate'] ?? null) ? $config['creatomate'] : [];
        $this->transport = $transport === null ? null : Closure::fromCallable($transport);
    }

    public function ready(): bool
    {
        $c = $this->settings;
        return ($c['enabled'] ?? null) === true
            && is_string($c['api_key'] ?? null)
            && preg_match('/\A[A-Za-z0-9_+.\/=\x2D]{16,512}\z/D', $c['api_key']) === 1
            && self::uuid($c['template_id'] ?? null)
            && is_string($c['text_element'] ?? null)
            && preg_match('/\A[A-Za-z0-9_-]{1,60}\z/D', $c['text_element']) === 1
            && is_int($c['daily_limit'] ?? null) && $c['daily_limit'] >= 1 && $c['daily_limit'] <= 10
            && is_int($c['service_id'] ?? null) && $c['service_id'] > 0
            && ($this->transport !== null || function_exists('curl_init'));
    }

    public function create(string $approvedCopy, string $nonce): array
    {
        $this->assertReady();
        if (strlen($approvedCopy) > self::MAX_COPY || trim($approvedCopy) === ''
            || preg_match('//u', $approvedCopy) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $approvedCopy) === 1
            || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $nonce) !== 1) {
            throw new RuntimeException('Invalid approved creative input.');
        }

        $payload = json_encode([
            'template_id' => $this->settings['template_id'],
            'modifications' => [$this->settings['text_element'] . '.text' => $approvedCopy],
            'max_width' => 1080,
            'max_height' => 1080,
            'metadata' => $nonce,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            throw new RuntimeException('Invalid approved creative input.');
        }
        return $this->normalize($this->request('POST', self::BASE, $payload, 202));
    }

    public function status(string $renderId): array
    {
        $this->assertReady();
        if (!self::uuid($renderId)) {
            throw new RuntimeException('Invalid creative render identifier.');
        }
        return $this->normalize($this->request('GET', self::BASE . '/' . $renderId, null, 200), $renderId);
    }

    public function checkApprovedTemplate(): array
    {
        $this->assertReady();
        $rows=$this->request('GET','https://api.creatomate.com/v2/templates',null,200,true);
        if(count($rows)>1000)throw new RuntimeException('Invalid creative template response.');
        foreach($rows as $r){
            if(!is_array($r)||($r['id']??null)!==$this->settings['template_id'])continue;
            $name=$r['name']??null;$updated=$r['updated_at']??null;
            if(!is_string($name)||trim($name)===''||strlen($name)>160||!preg_match('//u',$name)||!is_string($updated)||!preg_match('/^\d{4}-\d{2}-\d{2}T[0-9:.]+Z$/D',$updated))throw new RuntimeException('Invalid creative template metadata.');
            return ['id'=>$r['id'],'name'=>$name,'updated_at'=>$updated];
        }
        throw new RuntimeException('Approved creative template not found.');
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/Di', $value) === 1;
    }

    private function assertReady(): void
    {
        if (!$this->ready()) {
            throw new RuntimeException('Creative renderer is not configured.');
        }
    }

    private function request(string $method, string $url, ?string $json, int $expectedStatus,bool $expectList=false): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->settings['api_key'],
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        try {
            $response = $this->transport !== null
                ? ($this->transport)($method, $url, $headers, $json)
                : $this->curl($method, $url, $headers, $json);
            if (!is_array($response) || ($response['http_status'] ?? null) !== $expectedStatus
                || !is_string($response['body'] ?? null) || strlen($response['body']) > self::MAX_RESPONSE) {
                throw new RuntimeException();
            }
            $decoded = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || array_is_list($decoded)!==$expectList || (!$expectList&&(!empty($decoded['errors']) || !empty($decoded['warnings'])))) {
                throw new RuntimeException();
            }
            return $decoded;
        } catch (Throwable) {
            // Do not retain the original exception or report provider payload,
            // headers or credentials in errors returned to the calling app.
            throw new RuntimeException('Creative renderer request failed.');
        }
    }

    private function curl(string $method, string $url, array $headers, ?string $json): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException();
        }
        $body = '';
        try {
            $options = [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ];
            if ($json !== null) {
                $options[CURLOPT_POSTFIELDS] = $json;
            }
            if (!curl_setopt_array($handle, $options) || curl_exec($handle) === false) {
                throw new RuntimeException();
            }
            return ['http_status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'body' => $body];
        } finally {
            curl_close($handle);
        }
    }

    private function normalize(array $result, ?string $expectedId = null): array
    {
        $id = $result['id'] ?? null;
        $status = $result['status'] ?? null;
        if (!self::uuid($id) || ($expectedId !== null && $id !== $expectedId)
            || !is_string($status) || !in_array($status, self::STATES, true)
            || (array_key_exists('output_format', $result) && !in_array($result['output_format'], ['jpg','png'], true))
            || (array_key_exists('template_id', $result) && $result['template_id'] !== $this->settings['template_id'])) {
            throw new RuntimeException('Invalid creative renderer response.');
        }
        $url = null;
        if ($status === 'succeeded') {
            $candidate = $result['url'] ?? null;
            $prefix = 'https://cdn.creatomate.com/renders/' . $id;
            if ($candidate === $prefix . '.jpg') {
                $expectedFormat = 'jpg';
            } elseif ($candidate === $prefix . '.png') {
                $expectedFormat = 'png';
            } else {
                throw new RuntimeException('Invalid creative renderer image.');
            }
            if (array_key_exists('output_format', $result) && $result['output_format'] !== $expectedFormat) {
                throw new RuntimeException('Invalid creative renderer image.');
            }
            $url = $candidate;
        }
        return ['id' => $id, 'status' => $status, 'url' => $url];
    }
}
