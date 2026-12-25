<?php
declare(strict_types=1);

/**
 * Review-only adapter. No network transport, real credential access, or live
 * dispatch is available in this release. A later approved integration must
 * establish a separate provider contract and acceptance.
 */
final class SmmWorldAdapter
{
    private const ENDPOINT = 'https://my.smmworld.org/api/v2';

    public function __construct(
        private array $config,
        private ?Closure $transport = null
    ) {}

    public function enabled(): bool { return false; }

    private function fixture(string $action, array $params = []): array
    {
        // A closure can only be supplied by trusted local test code. The HTTP
        // entry point constructs AirApp without a transport.
        if ($this->transport === null || ($this->config['mode'] ?? '') !== 'sandbox') {
            throw new AirError('Provider integration is disabled in this review release.', 503);
        }
        if (($this->config['smmworld']['api_url'] ?? self::ENDPOINT) !== self::ENDPOINT) {
            throw new AirError('Provider endpoint is not allowlisted.', 503);
        }
        if (!in_array($action, ['balance','services','add','status','refill','cancel'], true)) {
            throw new AirError('Unsupported fixture action.', 400);
        }
        unset($params['key'], $params['action']);
        $params['key'] = 'TEST_FAKE_KEY_DO_NOT_USE';
        $params['action'] = $action;
        try {
            $result = ($this->transport)(self::ENDPOINT, $params);
        } catch (Throwable $e) {
            throw new AirError('Provider fixture failed.', 502);
        }
        if (!is_array($result) || array_key_exists('error', $result)) {
            throw new AirError('Provider fixture returned an invalid response.', 502);
        }
        return $result;
    }

    private function decimal(mixed $v): string
    {
        if (!is_string($v) && !is_int($v)) throw new AirError('Invalid fixture amount.', 502);
        $s = (string)$v;
        if (!preg_match('/^\\d{1,12}(?:\\.\\d{1,8})?$/D', $s)) throw new AirError('Invalid fixture amount.', 502);
        return $s;
    }

    private function idField(mixed $v): string
    {
        if ((!is_string($v) && !is_int($v)) || !preg_match('/^[1-9]\\d{0,17}$/D', (string)$v)) {
            throw new AirError('Invalid fixture identifier.', 502);
        }
        return (string)$v;
    }

    public function balance(): array
    {
        $data = $this->fixture('balance');
        $currency = $data['currency'] ?? 'USD';
        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new AirError('Invalid fixture currency.', 502);
        }
        return ['balance'=>$this->decimal($data['balance'] ?? null),'currency'=>$currency];
    }

    public function services(): array
    {
        $data = $this->fixture('services');
        if (!array_is_list($data) || count($data)>500) throw new AirError('Invalid fixture catalog.', 502);
        $out = [];
        foreach ($data as $row) {
            if (!is_array($row) || !is_string($row['name'] ?? null) || !is_int($row['min'] ?? null) ||
                !is_int($row['max'] ?? null) || $row['min']<1 || $row['max']<$row['min']) {
                throw new AirError('Invalid fixture service.', 502);
            }
            $out[] = ['service'=>(int)$this->idField($row['service']??null),
                'name'=>substr($row['name'],0,160),'rate'=>$this->decimal($row['rate']??null),
                'min'=>$row['min'],'max'=>$row['max']];
        }
        return $out;
    }

    public function add(array $data): array
    {
        $r=$this->fixture('add',$data);
        return ['order'=>$this->idField($r['order']??null)];
    }
    public function status(string $id): array
    {
        $r=$this->fixture('status',['order'=>$this->idField($id)]);
        $state=$r['status']??null;
        if (!is_string($state) || !in_array($state,['pending','in_progress','completed','partial','cancelled','failed','uncertain'],true)) {
            throw new AirError('Invalid fixture status.',502);
        }
        return ['status'=>$state];
    }
    public function refill(string $id): array
    {
        $r=$this->fixture('refill',['order'=>$this->idField($id)]);
        return ['refill'=>$this->idField($r['refill']??null)];
    }
    public function cancel(array $ids): array
    {
        if (!$ids || count($ids)>100) throw new AirError('Invalid fixture identifiers.',400);
        $safe=array_map(fn($v)=>$this->idField($v),$ids);
        $r=$this->fixture('cancel',['orders'=>implode(',',$safe)]);
        if (($r['ok']??false)!==true) throw new AirError('Fixture cancellation unconfirmed.',502);
        return ['ok'=>true,'count'=>count($safe)];
    }
}
