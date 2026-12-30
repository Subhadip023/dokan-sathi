<?php

namespace App\Http\Controllers;

use App\Models\Dokan;
use App\Models\MyMoneyConnection;
use App\Services\MyMoney\MyMoneyClient;
use App\Services\MyMoney\MyMoneyException;
use App\Services\MyMoney\MyMoneySync;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Connects the shop to the owner's MyMoney app. Owners only. */
class MyMoneyController extends Controller
{
    public function __construct(private MyMoneySync $sync)
    {
    }

    public function show(Request $request): Response
    {
        $connection = $this->dokan($request)->myMoneyConnection;

        return Inertia::render('my-money/index', [
            'connection' => $connection ? [
                ...$connection->only(['business', 'accounts', 'cash_account_id', 'bank_account_id', 'last_error']),
                'starts_on' => substr($connection->starts_on, 0, 10),
                'last_synced_at' => $connection->last_synced_at?->toIso8601String(),
                'waiting' => $this->sync->waiting($connection),
                'unrecorded' => $this->sync->unrecorded($connection),
            ] : null,
        ]);
    }

    /** Save the key and secret, once MyMoney accepts them. Also used to renew the secret. */
    public function connect(Request $request)
    {
        $dokan = $this->dokan($request);
        $validated = $request->validate([
            'api_key' => 'required|string|starts_with:mm_pk_|max:100',
            'api_secret' => 'required|string|starts_with:mm_sk_|max:100',
        ]);

        try {
            $answer = (new MyMoneyClient($validated['api_key'], $validated['api_secret']))->accounts();
        } catch (MyMoneyException $e) {
            throw ValidationException::withMessages(['api_key' => $e->getMessage()]);
        }

        $connection = $dokan->myMoneyConnection ?? new MyMoneyConnection(['dokan_id' => $dokan->id]);
        $isNewKey = $connection->api_key !== $validated['api_key'];
        $ids = array_column($answer['accounts'], 'id');

        if ($isNewKey && $connection->exists) {
            // Another key has its own entries in MyMoney, so what was sent with the old one doesn't count.
            $connection->entries()->delete();
        }
        $connection->fill([
            ...$validated,
            'business' => $answer['business'],
            'starts_on' => $answer['starts_on'],
            'accounts' => $answer['accounts'],
            'cash_account_id' => in_array($connection->cash_account_id, $ids) ? $connection->cash_account_id : null,
            'bank_account_id' => in_array($connection->bank_account_id, $ids) ? $connection->bank_account_id : null,
            'last_error' => null,
        ])->save();

        return redirect()->route('my-money.show')->with('success', 'Connected to MyMoney.');
    }

    public function accounts(Request $request)
    {
        $connection = $this->connection($request);
        $ids = array_column($connection->accounts, 'id');

        $connection->update($request->validate([
            'cash_account_id' => ['required', 'integer', Rule::in($ids)],
            'bank_account_id' => ['required', 'integer', Rule::in($ids), 'different:cash_account_id'],
        ], ['bank_account_id.different' => 'Choose two different accounts.']));

        return $this->sendNow($request);
    }

    public function sendNow(Request $request)
    {
        $connection = $this->connection($request);

        try {
            $this->sync->run($connection);
        } catch (LockTimeoutException) {
            return redirect()->route('my-money.show')->with('error', 'Entries are being sent already. Look again in a minute.');
        }

        return redirect()->route('my-money.show')->with($connection->last_error ? 'error' : 'success', $connection->last_error ?? 'MyMoney is up to date.');
    }

    public function disconnect(Request $request)
    {
        $this->connection($request)->delete();

        return redirect()->route('my-money.show')->with('success', 'Disconnected from MyMoney.');
    }

    private function connection(Request $request): MyMoneyConnection
    {
        return $this->dokan($request)->myMoneyConnection ?? abort(404, 'Not connected to MyMoney.');
    }

    private function dokan(Request $request): Dokan
    {
        abort_unless($request->user()->isOwner(), 403, 'Only store owners can manage MyMoney.');

        return $request->user()->currentDokan() ?? abort(404, 'No store found.');
    }
}
