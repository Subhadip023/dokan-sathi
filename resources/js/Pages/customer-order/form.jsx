import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import { toast } from 'react-hot-toast';
import { FaArrowLeft, FaPlus, FaTrash, FaUser, FaExclamationTriangle } from 'react-icons/fa';
import SearchableSelect from '@/Components/SearchableSelect';
import PaidByPicker from '@/Components/PaidByPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import { groupFamiliesTogether } from '@/lib/sortSizes';
import { getEffectiveRate, getFixedPrice, getListRate } from '@/lib/pricing';
import { isLoose, qtyMin, qtyStep, parseQty, formatQty, perUnit } from '@/lib/units';

const today = () => new Date().toISOString().split('T')[0];
const money = (n) => `₹${(Math.round((Number(n) || 0) * 100) / 100).toFixed(2)}`;
const blankItem = () => ({ product_id: '', qty: 1, rate: '', discount: 0 });

export default function CustomerOrderForm({ order = null, customers = [], products = [] }) {
    const isEdit = Boolean(order);
    const { data, setData, post, put, processing, errors } = useForm({
        customer_id: order?.customer_id ? String(order.customer_id) : '',
        order_date: order?.order_date || today(),
        delivery_date: order?.delivery_date || '',
        advance_paid: order?.advance_paid ?? 0,
        advance_paid_by: order?.advance_paid_by || 'cash',
        notes: order?.notes || '',
        items: order?.items?.length
            ? order.items.map((i) => ({ ...i, product_id: String(i.product_id) }))
            : [blankItem()],
    });

    const productOptions = useMemo(() => groupFamiliesTogether(products), [products]);
    const findProduct = (id) => products.find((p) => String(p.id) === String(id));
    const customer = customers.find((c) => String(c.id) === String(data.customer_id)) || null;

    const setItem = (index, field, value) => {
        const items = data.items.map((item, i) => {
            if (i !== index) return item;
            const next = { ...item, [field]: value };
            // Picking a product fills in this customer's price (fixed price, else group discount).
            if (field === 'product_id') next.rate = getEffectiveRate(findProduct(value), customer);
            return next;
        });
        setData('items', items);
    };

    const changeCustomer = (id) => {
        const c = customers.find((x) => String(x.id) === String(id)) || null;
        // Re-price lines for the new customer.
        setData((d) => ({
            ...d,
            customer_id: id,
            items: d.items.map((item) =>
                item.product_id ? { ...item, rate: getEffectiveRate(findProduct(item.product_id), c) } : item
            ),
        }));
    };

    const lines = data.items.map((item) => {
        const product = findProduct(item.product_id);
        const qty = parseQty(item.qty, product?.unit);
        const total = Math.max(0, qty * (parseFloat(item.rate) || 0) - (parseFloat(item.discount) || 0));
        const short = product && qty > (parseFloat(product.purchased_packets) || 0);
        return { product, qty, total, short };
    });
    const total = lines.reduce((sum, l) => sum + l.total, 0);
    const advance = parseFloat(data.advance_paid) || 0;

    const submit = (e) => {
        e.preventDefault();
        const options = {
            onSuccess: () => toast.success(isEdit ? 'Order updated' : 'Order booked'),
            onError: (err) => toast.error(Object.values(err)[0] || 'Please check the order'),
        };
        if (isEdit) put(route('customer-orders.update', order.id), options);
        else post(route('customer-orders.store'), options);
    };

    const fieldError = (key) => errors[key] && <p className="mt-1 text-xs text-red-600">{errors[key]}</p>;

    return (
        <AuthenticatedLayout header={isEdit ? `Edit ${order.order_number}` : 'New Customer Order'}>
            <Head title={isEdit ? 'Edit Customer Order' : 'New Customer Order'} />

            <form onSubmit={submit} className="mx-auto w-full max-w-5xl space-y-5 px-4 py-6 sm:px-6">
                <div className="flex items-center gap-3">
                    <Link href={route('customer-orders.index')} className="rounded-lg border border-gray-200 bg-white p-2 text-gray-600 hover:bg-gray-50" aria-label="Back to customer orders">
                        <FaArrowLeft />
                    </Link>
                    <div>
                        <h1 className="text-xl font-bold text-gray-900">{isEdit ? `Edit ${order.order_number}` : 'Book a customer order'}</h1>
                        <p className="text-sm text-gray-500">Stock is not touched until you deliver. Delivery creates the sale invoice.</p>
                    </div>
                </div>

                <section className="grid gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div className="sm:col-span-2">
                        <label htmlFor="customer_id" className="mb-1 block text-xs font-medium text-gray-700">Customer <span className="text-red-500">*</span></label>
                        <SearchableSelect
                            id="customer_id"
                            options={customers}
                            value={data.customer_id}
                            onChange={changeCustomer}
                            placeholder="Choose customer"
                            searchPlaceholder="Search name, phone, shop..."
                            icon={FaUser}
                            error={Boolean(errors.customer_id)}
                        />
                        {customer?.group?.is_active && (
                            <p className="mt-1 text-[11px] text-purple-700">Prices use the “{customer.group.name}” group rate.</p>
                        )}
                        {fieldError('customer_id')}
                    </div>
                    <div>
                        <label htmlFor="order_date" className="mb-1 block text-xs font-medium text-gray-700">Order date <span className="text-red-500">*</span></label>
                        <input id="order_date" type="date" value={data.order_date} onChange={(e) => setData('order_date', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
                        {fieldError('order_date')}
                    </div>
                    <div>
                        <label htmlFor="delivery_date" className="mb-1 block text-xs font-medium text-gray-700">Promised delivery</label>
                        <input id="delivery_date" type="date" min={data.order_date} value={data.delivery_date} onChange={(e) => setData('delivery_date', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                        {fieldError('delivery_date')}
                    </div>
                </section>

                <section className="rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3">
                        <h2 className="text-sm font-bold uppercase tracking-wide text-gray-700">Items ({data.items.length})</h2>
                        {fieldError('items')}
                    </div>

                    <div className="divide-y divide-gray-100">
                        {data.items.map((item, idx) => {
                            const { product, total: lineTotal, short } = lines[idx];
                            const unit = product?.unit;
                            return (
                                <div key={idx} className="grid gap-3 p-4 md:grid-cols-12 md:items-start">
                                    <div className="md:col-span-5">
                                        <label className="mb-1 block text-[11px] font-semibold uppercase text-gray-500">Product</label>
                                        <SearchableSelect
                                            options={productOptions}
                                            value={item.product_id}
                                            onChange={(val) => setItem(idx, 'product_id', val)}
                                            placeholder="Search product..."
                                            error={Boolean(errors[`items.${idx}.product_id`])}
                                        />
                                        {product && (
                                            <p className="mt-1 text-[11px] text-gray-500">
                                                {getFixedPrice(product, customer) !== null ? 'Fixed price' : 'List'} ₹{getListRate(product, customer)}{perUnit(unit)} · In stock {formatQty(product.purchased_packets, unit)}
                                            </p>
                                        )}
                                        {short && (
                                            <p className="mt-1 flex items-center gap-1 text-[11px] font-medium text-amber-700">
                                                <FaExclamationTriangle /> More than in stock. You can book it, but you’ll need the stock to deliver.
                                            </p>
                                        )}
                                        {fieldError(`items.${idx}.product_id`)}
                                    </div>
                                    <div className="md:col-span-2">
                                        <label className="mb-1 block text-[11px] font-semibold uppercase text-gray-500">Qty {isLoose(unit) ? `(${unit})` : '(pkts)'}</label>
                                        <input type="number" inputMode="decimal" min={qtyMin(unit)} step={qtyStep(unit)} value={item.qty} onChange={(e) => setItem(idx, 'qty', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
                                        {fieldError(`items.${idx}.qty`)}
                                    </div>
                                    <div className="md:col-span-2">
                                        <label className="mb-1 block text-[11px] font-semibold uppercase text-gray-500">Rate ₹{perUnit(unit)}</label>
                                        <input type="number" inputMode="decimal" min="0" step="0.01" value={item.rate} onChange={(e) => setItem(idx, 'rate', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
                                        {fieldError(`items.${idx}.rate`)}
                                    </div>
                                    <div className="md:col-span-1">
                                        <label className="mb-1 block text-[11px] font-semibold uppercase text-gray-500">Disc ₹</label>
                                        <input type="number" inputMode="decimal" min="0" step="0.01" value={item.discount} onChange={(e) => setItem(idx, 'discount', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                                    </div>
                                    <div className="flex items-end justify-between gap-2 md:col-span-2 md:flex-col md:items-end">
                                        <span className="text-[11px] font-semibold uppercase text-gray-500 md:hidden">Line total</span>
                                        <span className="font-mono text-sm font-bold text-gray-900 md:pt-6">{money(lineTotal)}</span>
                                        <button
                                            type="button"
                                            onClick={() => data.items.length > 1 ? setData('items', data.items.filter((_, i) => i !== idx)) : toast.error('An order needs at least one item')}
                                            className="rounded p-1.5 text-rose-500 hover:bg-rose-50 hover:text-rose-700"
                                            aria-label="Remove item"
                                        >
                                            <FaTrash size={13} />
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="border-t border-gray-100 p-4">
                        <button type="button" onClick={() => setData('items', [...data.items, blankItem()])} className="inline-flex items-center gap-2 rounded-lg border border-dashed border-indigo-300 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                            <FaPlus size={11} /> Add item
                        </button>
                    </div>
                </section>

                <section className="grid gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:grid-cols-2">
                    <div className="space-y-3">
                        <div>
                            <label htmlFor="advance_paid" className="mb-1 block text-xs font-medium text-gray-700">Advance received (₹)</label>
                            <input id="advance_paid" type="number" inputMode="decimal" min="0" step="0.01" value={data.advance_paid} onChange={(e) => setData('advance_paid', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            {fieldError('advance_paid')}
                        </div>
                        {parseFloat(data.advance_paid) > 0 && (
                            <PaidByPicker label="Advance paid by" value={data.advance_paid_by} onChange={(value) => setData('advance_paid_by', value)} />
                        )}
                        <div>
                            <label htmlFor="notes" className="mb-1 block text-xs font-medium text-gray-700">Notes</label>
                            <textarea id="notes" rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} placeholder="e.g. deliver to shop, call before coming" className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                        </div>
                    </div>
                    <dl className="space-y-2 self-end rounded-lg bg-gray-50 p-4 text-sm">
                        <div className="flex justify-between"><dt className="text-gray-600">Order total</dt><dd className="font-mono font-semibold">{money(total)}</dd></div>
                        <div className="flex justify-between"><dt className="text-gray-600">Advance</dt><dd className="font-mono">− {money(advance)}</dd></div>
                        <div className="flex justify-between border-t border-gray-200 pt-2 text-base"><dt className="font-semibold text-gray-900">Balance on delivery</dt><dd className="font-mono font-bold text-indigo-700">{money(Math.max(0, total - advance))}</dd></div>
                        {advance > total + 0.005 && <p className="text-xs text-red-600">Advance is more than the order total.</p>}
                    </dl>
                </section>

                <div className="flex justify-end gap-3">
                    <Link href={route('customer-orders.index')} className="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Cancel</Link>
                    <PrimaryButton type="submit" disabled={processing}>{processing ? 'Saving…' : isEdit ? 'Save changes' : 'Book order'}</PrimaryButton>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
