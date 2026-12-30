import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'react-hot-toast';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';

const card = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6';
const formatDate = (date) => {
    const [y, m, d] = date.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};
const showResult = (page) => {
    const { success, error } = page.props.flash;
    if (error) toast.error(error, { duration: 6000 });
    else if (success) toast.success(success);
};

function KeyForm({ onDone, submitLabel }) {
    const form = useForm({ api_key: '', api_secret: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('my-money.connect'), {
            preserveScroll: true,
            onSuccess: (page) => {
                form.reset();
                showResult(page);
                onDone?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div>
                <InputLabel htmlFor="api_key" value="Key" />
                <TextInput id="api_key" autoComplete="off" spellCheck={false} placeholder="mm_pk_…" className="mt-1 block w-full" value={form.data.api_key} onChange={(e) => form.setData('api_key', e.target.value.trim())} required />
                <InputError message={form.errors.api_key} className="mt-1" />
            </div>
            <div>
                <InputLabel htmlFor="api_secret" value="Secret" />
                <TextInput id="api_secret" type="password" autoComplete="off" placeholder="mm_sk_…" className="mt-1 block w-full" value={form.data.api_secret} onChange={(e) => form.setData('api_secret', e.target.value.trim())} required />
                <InputError message={form.errors.api_secret} className="mt-1" />
            </div>
            <PrimaryButton type="submit" disabled={form.processing}>{form.processing ? 'Checking…' : submitLabel}</PrimaryButton>
        </form>
    );
}

function AccountsForm({ connection }) {
    const accounts = connection.accounts;
    // Suggest the account with "cash" in its name; nothing is sent until the owner saves.
    const cash = accounts.find((a) => /cash/i.test(a.name));
    const bank = accounts.find((a) => a.type === 'asset' && a.id !== cash?.id);
    const form = useForm({
        cash_account_id: connection.cash_account_id ?? cash?.id ?? '',
        bank_account_id: connection.bank_account_id ?? bank?.id ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('my-money.accounts'), { preserveScroll: true, onSuccess: showResult });
    };

    const select = (name, label) => (
        <div>
            <InputLabel htmlFor={name} value={label} />
            <select id={name} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} className="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required>
                <option value="" disabled>Choose an account</option>
                {accounts.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
            </select>
            <InputError message={form.errors[name]} className="mt-1" />
        </div>
    );

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                {select('cash_account_id', 'Cash goes to')}
                {select('bank_account_id', 'Bank / UPI goes to')}
            </div>
            <PrimaryButton type="submit" disabled={form.processing}>{connection.cash_account_id ? 'Save accounts' : 'Start sending'}</PrimaryButton>
        </form>
    );
}

export default function MyMoney({ connection }) {
    const [isChangingKey, setIsChangingKey] = useState(false);
    const [isSending, setIsSending] = useState(false);
    const isReady = Boolean(connection?.cash_account_id && connection?.bank_account_id);

    const sendNow = () =>
        router.post(route('my-money.send'), {}, {
            preserveScroll: true,
            onStart: () => setIsSending(true),
            onFinish: () => setIsSending(false),
            onSuccess: showResult,
        });

    const disconnect = () => {
        if (confirm('Stop sending to MyMoney? Entries already there stay. If you connect again later, use the same key, or entries could be counted twice.')) {
            router.delete(route('my-money.disconnect'), { onSuccess: showResult });
        }
    };

    return (
        <AuthenticatedLayout header="MyMoney">
            <Head title="MyMoney" />

            <div className="mx-auto w-full max-w-2xl space-y-5 px-4 py-6 sm:px-6">
                <div>
                    <h1 className="text-xl font-bold text-gray-900">MyMoney</h1>
                    <p className="mt-1 text-sm text-gray-600">Sends sales, supplier payments and overheads to your MyMoney app, so you enter them only here.</p>
                </div>

                {!connection && (
                    <section className={card}>
                        <h2 className="font-semibold text-gray-900">Connect</h2>
                        <p className="mb-4 mt-1 text-sm text-gray-600">In MyMoney, open More, then Connected apps, and choose Connect app. Copy the key and secret here.</p>
                        <KeyForm submitLabel="Connect" />
                    </section>
                )}

                {connection && (
                    <>
                        {isReady && (
                            <section className={card} aria-live="polite">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h2 className="font-semibold text-gray-900">
                                            {connection.last_error ? 'Some entries were not sent' : connection.waiting > 0 ? `${connection.waiting} entries waiting` : 'Up to date'}
                                        </h2>
                                        {connection.last_error && <p className="mt-1 text-sm text-red-700">{connection.last_error}</p>}
                                        <p className="mt-1 text-sm text-gray-600">
                                            {connection.last_synced_at
                                                ? `Last complete send: ${new Date(connection.last_synced_at).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' })}`
                                                : 'Nothing sent yet'}
                                        </p>
                                    </div>
                                    <SecondaryButton type="button" onClick={sendNow} disabled={isSending}>{isSending ? 'Sending…' : 'Send now'}</SecondaryButton>
                                </div>

                                {(connection.unrecorded.orders > 0 || connection.unrecorded.overheads > 0) && (
                                    <div className="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                                        <p className="font-semibold">Not sent, because &ldquo;Paid by&rdquo; is empty:</p>
                                        <ul className="mt-1 list-disc pl-5">
                                            {connection.unrecorded.orders > 0 && <li><Link href={route('orders.index')} className="underline">{connection.unrecorded.orders} received supplier orders</Link></li>}
                                            {connection.unrecorded.overheads > 0 && <li><Link href={route('overhead-costs.index')} className="underline">{connection.unrecorded.overheads} overhead costs</Link></li>}
                                        </ul>
                                    </div>
                                )}
                            </section>
                        )}

                        <section className={card}>
                            <h2 className="font-semibold text-gray-900">{connection.business}</h2>
                            <p className="mb-4 mt-1 text-sm text-gray-600">Sends everything paid from {formatDate(connection.starts_on)} on. Earlier money is already in your MyMoney balances.</p>
                            {connection.accounts.length < 2 ? (
                                <p className="text-sm text-gray-700">This business needs a cash account and a bank account in MyMoney. Add them there, then enter the key again below.</p>
                            ) : (
                                <AccountsForm key={connection.accounts.map((a) => a.id).join()} connection={connection} />
                            )}
                        </section>

                        <section className={card}>
                            {isChangingKey ? (
                                <KeyForm submitLabel="Save key" onDone={() => setIsChangingKey(false)} />
                            ) : (
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <button type="button" onClick={() => setIsChangingKey(true)} className="text-sm font-semibold text-indigo-700 underline underline-offset-4">Enter a new key or secret</button>
                                    <button type="button" onClick={disconnect} className="text-sm font-semibold text-red-700 underline underline-offset-4">Disconnect</button>
                                </div>
                            )}
                        </section>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
