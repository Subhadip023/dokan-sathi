import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { toast } from 'react-hot-toast';
import { FaArrowLeft } from 'react-icons/fa';
import PrimaryButton from '@/Components/PrimaryButton';
import { calculateGroupRate } from '@/lib/pricing';
import { groupFamiliesTogether } from '@/lib/sortSizes';
import { isLoose, perUnit } from '@/lib/units';

const money = (n) => `₹${(Number(n) || 0).toFixed(2)}`;

export default function CustomerPrices({ customer, products }) {
    const saved = Object.fromEntries(customer.prices.map((p) => [p.product_id, String(p.price)]));
    const [prices, setPrices] = useState(saved);
    const [search, setSearch] = useState('');
    const [onlyFixed, setOnlyFixed] = useState(false);
    const { put, transform, processing, errors } = useForm({});

    const valueOf = (id) => prices[id] ?? '';
    const changed = products.filter((p) => valueOf(p.id) !== (saved[p.id] ?? ''));
    const term = search.trim().toLowerCase();
    const sorted = useMemo(() => groupFamiliesTogether(products), [products]);
    const matches = (p) => [p.name, p.variant_label, p.description].some((text) => text?.toLowerCase().includes(term));
    const visible = sorted.filter((p) => matches(p) && (!onlyFixed || valueOf(p.id) !== '' || saved[p.id]));

    const submit = (e) => {
        e.preventDefault();
        transform(() => ({
            prices: changed.map((p) => ({ product_id: p.id, price: valueOf(p.id) === '' ? null : valueOf(p.id) })),
        }));
        put(route('coustomers.prices.update', customer.id), {
            preserveScroll: true,
            onSuccess: () => toast.success('Fixed prices saved'),
            onError: (err) => toast.error(Object.values(err)[0] || 'Could not save prices'),
        });
    };

    return (
        <AuthenticatedLayout header="Fixed Prices">
            <Head title={`Fixed prices: ${customer.name}`} />
            <form onSubmit={submit} className="mx-auto w-full max-w-4xl space-y-4 px-4 py-6 sm:px-6">
                <div className="flex items-center gap-3">
                    <Link href={route('coustomers.index')} className="rounded-lg border border-gray-200 bg-white p-2 text-gray-600 hover:bg-gray-50" aria-label="Back to customers">
                        <FaArrowLeft />
                    </Link>
                    <div>
                        <h1 className="text-xl font-bold text-gray-900">Fixed prices for {customer.name}</h1>
                        <p className="text-sm text-gray-500">
                            Leave a price empty to use {customer.group?.is_active ? `the “${customer.group.name}” group price` : 'the normal price'}. Old bills do not change.
                        </p>
                    </div>
                </div>
                <p className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">This page shows your cost. Don’t open it in front of customers.</p>

                <div className="flex flex-wrap items-center gap-4">
                    <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search product, size or description" aria-label="Search product" className="min-w-0 flex-1 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    <label className="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" checked={onlyFixed} onChange={(e) => setOnlyFixed(e.target.checked)} className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                        Only fixed prices
                    </label>
                </div>

                <ul className="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white shadow-sm">
                    {visible.length === 0 && <li className="p-6 text-center text-sm text-gray-500">No products found.</li>}
                    {visible.map((p) => {
                        const value = valueOf(p.id);
                        const belowCost = value !== '' && parseFloat(value) < parseFloat(p.cost_rate);
                        const error = errors[`prices.${changed.indexOf(p)}.price`];
                        return (
                            <li key={p.id} className="flex items-center justify-between gap-4 p-3 sm:px-4">
                                <div className="min-w-0">
                                    <label htmlFor={`price-${p.id}`} className="block break-words text-sm font-semibold text-gray-900">
                                        {p.name}{!p.is_active && <span className="ml-2 text-xs font-normal text-gray-500">Inactive</span>}
                                    </label>
                                    <p className="text-xs font-medium text-gray-700">
                                        {p.variant_label && <>Size: {p.variant_label} · </>}
                                        {isLoose(p.unit) ? `Loose (${p.unit})` : `Pack of ${p.packet_size} pcs`}
                                    </p>
                                    {p.description && <p className="break-words text-xs text-gray-600">{p.description}</p>}
                                    <p className="text-xs text-gray-500">
                                        Cost {money(p.cost_rate)} · Normal {money(p.selling_rate)}{perUnit(p.unit)}
                                        {customer.group?.is_active && <> · Group {money(calculateGroupRate(p, customer.group))}</>}
                                    </p>
                                    {belowCost && <p className="text-xs font-semibold text-red-600">Below cost: you lose {money(p.cost_rate - value)} on each.</p>}
                                    {error && <p className="text-xs text-red-600">{error}</p>}
                                </div>
                                <div className="relative w-28 shrink-0">
                                    <span className="absolute inset-y-0 left-0 flex items-center pl-2 text-sm text-gray-500">₹</span>
                                    <input id={`price-${p.id}`} type="number" inputMode="decimal" min="0.01" step="0.01" value={value} onChange={(e) => setPrices((all) => ({ ...all, [p.id]: e.target.value }))} placeholder="Not fixed" className={`w-full rounded-md pl-6 text-right text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 ${belowCost ? 'border-red-400' : 'border-gray-300'}`} />
                                </div>
                            </li>
                        );
                    })}
                </ul>

                <div className="sticky bottom-0 flex items-center justify-end gap-3 border-t border-gray-200 bg-gray-100 py-3">
                    <span className="text-sm text-gray-600">{changed.length === 0 ? 'No changes' : `${changed.length} changed`}</span>
                    <PrimaryButton type="submit" disabled={processing || changed.length === 0}>{processing ? 'Saving…' : 'Save prices'}</PrimaryButton>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
