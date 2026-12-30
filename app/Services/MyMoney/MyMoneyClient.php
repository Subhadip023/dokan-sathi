<?php

namespace App\Services\MyMoney;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Sends signed requests to MyMoney. See docs/api.md in the MyMoney repository. */
class MyMoneyClient
{
    public function __construct(private string $key, private string $secret)
    {
    }

    /** @return array{business: string, starts_on: string, accounts: array<int, array{id: int, name: string, type: string}>} */
    public function accounts(): array
    {
        return $this->send('GET', '/accounts');
    }

    public function put(string $id, array $entry): void
    {
        $this->send('PUT', "/transactions/{$id}", $entry);
    }

    public function delete(string $id): void
    {
        $this->send('DELETE', "/transactions/{$id}");
    }

    private function send(string $method, string $path, ?array $data = null): array
    {
        $url = rtrim(config('services.my_money.url'), '/').$path;
        $body = $data === null ? '' : json_encode($data);
        $time = (string) time();
        $signature = hash_hmac('sha256', implode('.', [$time, $method, parse_url($url, PHP_URL_PATH), $body]), $this->secret);

        $request = Http::acceptJson()->timeout(10)->withoutRedirecting()->withHeaders([
            'X-Api-Key' => $this->key,
            'X-Api-Timestamp' => $time,
            'X-Api-Signature' => $signature,
        ]);
        if ($data !== null) {
            $request->withBody($body, 'application/json');
        }

        try {
            $response = $request->send($method, $url);
        } catch (ConnectionException) {
            throw new MyMoneyException('MyMoney could not be reached.', stop: true);
        }

        if ($response->successful() && $response->json('success') === true) {
            return $response->json();
        }

        $reason = collect($response->json('errors'))->flatten()->first() ?? $response->json('message') ?? 'It gave no reason.';

        // Only a refused entry (422) is worth skipping; anything else would fail for every entry.
        throw new MyMoneyException(match ($response->status()) {
            401 => "MyMoney refused the key: {$reason}",
            422 => $reason,
            429 => 'MyMoney is busy. The rest will be sent next time.',
            default => "MyMoney answered with error {$response->status()}.",
        }, stop: $response->status() !== 422);
    }
}
