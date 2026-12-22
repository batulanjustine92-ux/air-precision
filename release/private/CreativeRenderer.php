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

        // Recheck the exact template immediately before submitting a paid render.
        $approved = $this->approvedTemplate();
        $payload = json_encode([
            'template_id' => $this->settings['template_id'],
            'modifications' => [$this->settings['text_element'] . '.text' => $approvedCopy, 'output_format' => $approved['output_format']],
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
        $result = $this->approvedTemplate();
        unset($result['output_format']);
        return $result;
    }

    private function approvedTemplate(): array
    {
        $id = $this->settings['template_id'];
        $r = $this->request('GET', 'https://api.creatomate.com/v2/templates/' . $id, null, 200);
        if (($r['id'] ?? null) !== $id) {
            throw new RuntimeException('Approved creative template not found.');
        }
        $name=$r['name']??null;$updated=$r['updated_at']??null;
        if(!is_string($name)||trim($name)===''||strlen($name)>160||!preg_match('//u',$name)||
            preg_match('/[\x00-\x1F\x7F]/',$name)||!is_string($updated)||
            !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/D',$updated)) {
            throw new RuntimeException('Invalid creative template metadata.');
        }
        $source=$r['source']??null;
        if(!is_array($source)||!in_array($source['output_format']??null,['jpg','png'],true)) {
            throw new RuntimeException('Approved template must explicitly produce an image.');
        }
        // Static text and image templates only. Disallow nested generation,
        // transcription and arbitrary third-party assets.
        $matches=0;$count=0;
        $this->inspectTemplateElements($source['elements']??null,$matches,$count,0);
        if($matches!==1)throw new RuntimeException('Approved template requires one named text element.');
        if(isset($source['fonts'])){
            if(!is_array($source['fonts'])||!array_is_list($source['fonts'])||count($source['fonts'])>30)
                throw new RuntimeException('Unsupported creative template assets.');
            foreach($source['fonts'] as $font){
                if(!is_array($font)||!self::staticAsset($font['source']??null))
                    throw new RuntimeException('Unsupported creative template assets.');
            }
        }
        return ['id'=>$id,'name'=>$name,'updated_at'=>$updated,'output_format'=>$source['output_format']];
    }

    private function inspectTemplateElements(mixed $elements,int &$matches,int &$count,int $depth):void
    {
        if(!is_array($elements)||!array_is_list($elements)||$depth>10) {
            throw new RuntimeException('Unsupported creative template elements.');
        }
        foreach($elements as $element){
            if(++$count>200||!is_array($element)||!in_array($element['type']??null,['text','shape','image','composition'],true)||
                isset($element['provider'])||isset($element['transcript_source'])) {
                throw new RuntimeException('Unsupported creative template elements.');
            }
            $type=$element['type'];
            $name=$element['name']??null;
            if(is_string($name)&&strcasecmp($name,$this->settings['text_element'])===0){
                if($type!=='text')throw new RuntimeException('Approved template requires one named text element.');
                ++$matches;
            }
            if($type==='image'&&!self::staticAsset($element['source']??null)) {
                throw new RuntimeException('Unsupported creative template assets.');
            }
            if($type==='composition'){
                $this->inspectTemplateElements($element['elements']??null,$matches,$count,$depth+1);
            }elseif(isset($element['elements'])){
                throw new RuntimeException('Unsupported creative template elements.');
            }
        }
    }

    private static function staticAsset(mixed $value):bool
    {
        // Uploaded file GUIDs, or an exact Creatomate CDN origin and simple
        // static path; never query parameters, credentials or dot traversal.
        return self::uuid($value)||(is_string($value)&&strlen($value)<=512&&
            preg_match('~\Ahttps://cdn\.creatomate\.com/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}\z~D',$value)===1);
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

    private function request(string $method, string $url, ?string $json, int $expectedStatus): array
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
            if (!is_array($decoded) || array_is_list($decoded) || !empty($decoded['errors']) || !empty($decoded['warnings'])) {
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
