import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { toast } from 'react-hot-toast';
import debounce from 'lodash/debounce';
import { FaPlus, FaTruck, FaEdit, FaTimes, FaTrash, FaFilePdf, FaSearch } from 'react-icons/fa';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import PaidByPicker from '@/Components/PaidByPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { formatQty } from '@/lib/units';

const today = () => new Date().toISOString().split('T')[0];
const money = (n) => `₹${(Math.round((Number(n) || 0) * 100) / 100).toFixed(2)}`;

const STATUS_STYLES = {
    pending: 'bg-amber-50 text-amber-800 ring-amber-200',
    delivered: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
    cancelled: 'bg-gray-100 text-gray-600 ring-gray-200',
};

const isOverdue = (order) => order.status === 'pending' && order.delivery_date && order.delivery_date < today();

export default function CustomerOrderIndex({ orders, summary, filters }) {
    const [search, setSearch] = useState(filters.search || '');
    const [delivering, setDelivering] = useState(null);

    const reload = (params) => router.get(route('customer-orders.index'), { search, status: filters.status, ...params }, { preserveState: true, replace: true });
    const debouncedSearch = useCallback(debounce((value, status) => router.get(route('customer-orders.index'), { search: value, status }, { preserveState: true, replace: true }), 400), []);

    const deliverForm = useForm({ sale_date: today(), paid_now: 0, paid_by: 'cash' });

    const openDeliver = (order) => {
        deliverForm.clearErrors();
        deliverForm.setData({ sale_date: today(), paid_now: order.balance, paid_by: 'cash' });
        setDelivering(order);
    };

    const submitDeliver = (e) => {
        e.preventDefault();
        deliverForm.patch(route('customer-orders.deliver', delivering.id), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`${delivering.order_number} delivered. Sale invoice created.`);
                setDelivering(null);
            },
            onError: (err) => toast.error(Object.values(err)[0] || 'Could not deliver', { duration: 6000 }),
        });
    };

    const act = (method, url, confirmText, success) => {
        if (confirmText && !confirm(confirmText)) return;
        router[method](url, {}, {
            preserveScroll: true,
            onSuccess: () => toast.success(success),
            onError: (err) => toast.error(Object.values(err)[0] || 'Something went wrong'),
        });
    };

    const paidAtDelivery = delivering ? delivering.advance_paid + (parseFloat(deliverForm.data.paid_now) || 0) : 0;
    const dueAfter = delivering ? Math.max(0, delivering.total - paidAtDelivery) : 0;

    return (
        <AuthenticatedLayout header="Customer Orders">
            <Head title="Customer Orders" />

            <div className="mx-auto w-full max-w-6xl space-y-5 px-4 py-6 sm:px-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-bold text-gray-900">Customer Orders</h1>
                        <p className="text-sm text-gray-500">Bookings from customers. Stock goes out only when you deliver.</p>
                    </div>
                    <Link href={route('customer-orders.create')} className="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">
                        <FaPlus size={12} /> New order
                    </Link>
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {[
                        ['Pending orders', summary.pendingCount, 'text-gray-900'],
                        ['Pending value', money(summary.pendingValue), 'text-indigo-700'],
                        ['Advance held', money(summary.advanceHeld), 'text-emerald-700'],
                        ['Overdue', summary.overdueCount, summary.overdueCount > 0 ? 'text-rose-600' : 'text-gray-900'],
                    ].map(([label, value, color]) => (
                        <div key={label} className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                            <p className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</p>
                            <p className={`mt-1 font-mono text-xl font-bold ${color}`}>{value}</p>
                        </div>
                    ))}
                </div>

                <div className="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-3 shadow-sm md:flex-row md:items-center md:justify-between">
                    <div className="inline-flex flex-wrap gap-1 rounded-lg bg-gray-50 p-1 text-sm" role="tablist" aria-label="Order status">
                        {[['', 'All'], ['pending', 'Pending'], ['delivered', 'Delivered'], ['cancelled', 'Cancelled']].map(([value, label]) => (
                            <button key={value} type="button" role="tab" aria-selected={filters.status === value} onClick={() => reload({ status: value })}
                                className={`rounded-md px-3 py-1.5 font-medium ${filters.status === value ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800'}`}>
                                {label}
                            </button>
                        ))}
                    </div>
                    <label className="relative block md:w-72">
                        <span className="sr-only">Search orders</span>
                        <FaSearch className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" size={12} />
                        <input value={search} onChange={(e) => { setSearch(e.target.value); debouncedSearch(e.target.value, filters.status); }} placeholder="Order no., customer, product..." className="w-full rounded-md border-gray-300 pl-8 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </label>
                </div>

                {orders.data.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center">
                        <p className="font-medium text-gray-900">No customer orders{filters.status ? ` (${filters.status})` : ''}</p>
                        <p className="mt-1 text-sm text-gray-500">When a customer asks for items to collect or deliver later, book them here.</p>
                    </div>
                ) : (
                    <ul className="space-y-3">
                        {orders.data.map((order) => (
                            <li key={order.id} className={`rounded-xl border bg-white p-4 shadow-sm ${isOverdue(order) ? 'border-rose-300' : 'border-gray-200'}`}>
                                <div className="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-sm font-bold text-gray-900">{order.order_number}</span>
                                            <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold capitalize ring-1 ${STATUS_STYLES[order.status]}`}>{order.status}</span>
                                            {isOverdue(order) && <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-200">Overdue</span>}
                                        </div>
                                        <p className="mt-1 font-semibold text-gray-900">
                                            {order.customer?.name}
                                            {order.customer?.shop_name && <span className="font-normal text-gray-500"> · {order.customer.shop_name}</span>}
                                        </p>
                                        <p className="text-xs text-gray-500">
                                            Booked {order.order_date}
                                            {order.delivery_date && <> · Deliver by <span className={isOverdue(order) ? 'font-semibold text-rose-600' : ''}>{order.delivery_date}</span></>}
                                            {order.delivered_at && <> · Delivered {order.delivered_at.slice(0, 10)}</>}
                                        </p>
                                        <p className="mt-2 text-sm text-gray-700">
                                            {order.items.map((i) => `${i.name} × ${formatQty(i.qty, i.unit)}`).join(', ')}
                                        </p>
                                        {order.notes && <p className="mt-1 text-xs italic text-gray-500">{order.notes}</p>}
                                    </div>

                                    <div className="flex shrink-0 flex-col gap-2 md:items-end">
                                        <dl className="grid grid-cols-3 gap-3 text-right text-xs md:min-w-[260px]">
                                            <div><dt className="text-gray-500">Total</dt><dd className="font-mono font-semibold text-gray-900">{money(order.total)}</dd></div>
                                            <div><dt className="text-gray-500">Advance</dt><dd className="font-mono text-emerald-700">{money(order.advance_paid)}</dd></div>
                                            <div><dt className="text-gray-500">Balance</dt><dd className="font-mono font-semibold text-indigo-700">{order.status === 'pending' ? money(order.balance) : '—'}</dd></div>
                                        </dl>
                                        <div className="flex flex-wrap gap-2 md:justify-end">
                                            {order.status === 'pending' && (
                                                <>
                                                    <button onClick={() => openDeliver(order)} className="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"><FaTruck /> Deliver</button>
                                                    <Link href={route('customer-orders.edit', order.id)} className="inline-flex items-center gap-1.5 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"><FaEdit /> Edit</Link>
                                                    <button onClick={() => act('patch', route('customer-orders.cancel', order.id), `Cancel ${order.order_number}?${order.advance_paid > 0 ? `\n\nRemember to return the ${money(order.advance_paid)} advance to the customer.` : ''}`, 'Order cancelled')} className="inline-flex items-center gap-1.5 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"><FaTimes /> Cancel</button>
                                                </>
                                            )}
                                            {order.status === 'delivered' && order.sale_ids.length > 0 && (
                                                <a href={route('sales.invoice.pdf', { sale_ids: order.sale_ids.join(',') })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"><FaFilePdf /> Invoice</a>
                                            )}
                                            {order.status !== 'delivered' && (
                                                <button onClick={() => act('delete', route('customer-orders.destroy', order.id), `Delete ${order.order_number}? This can't be undone.`, 'Order deleted')} className="rounded-md p-1.5 text-rose-500 hover:bg-rose-50 hover:text-rose-700" aria-label={`Delete ${order.order_number}`}><FaTrash size={13} /></button>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination links={orders.links} />
            </div>

            <Modal show={Boolean(delivering)} onClose={() => setDelivering(null)} maxWidth="md">
                {delivering && (
                    <form onSubmit={submitDeliver} className="space-y-4 p-6">
                        <div>
                            <h3 className="text-lg font-bold text-gray-900">Deliver {delivering.order_number}</h3>
                            <p className="text-sm text-gray-500">This creates the sale invoice for {delivering.customer?.name} and takes the items out of stock.</p>
                        </div>
                        <ul className="divide-y divide-gray-100 rounded-lg border border-gray-200 text-sm">
                            {delivering.items.map((i) => (
                                <li key={i.id} className="flex justify-between px-3 py-2">
                                    <span>{i.name} × {formatQty(i.qty, i.unit)}</span>
                                    <span className="font-mono">{money(i.line_total)}</span>
                                </li>
                            ))}
                        </ul>
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label htmlFor="sale_date" className="mb-1 block text-xs font-medium text-gray-700">Delivery date</label>
                                <input id="sale_date" type="date" value={deliverForm.data.sale_date} onChange={(e) => deliverForm.setData('sale_date', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm" required />
                            </div>
                            <div>
                                <label htmlFor="paid_now" className="mb-1 block text-xs font-medium text-gray-700">Paid now (₹)</label>
                                <input id="paid_now" type="number" inputMode="decimal" min="0" step="0.01" value={deliverForm.data.paid_now} onChange={(e) => deliverForm.setData('paid_now', e.target.value)} className="w-full rounded-md border-gray-300 text-sm shadow-sm" />
                                {deliverForm.errors.paid_now && <p className="mt-1 text-xs text-red-600">{deliverForm.errors.paid_now}</p>}
                            </div>
                        </div>
                        {parseFloat(deliverForm.data.paid_now) > 0 && (
                            <PaidByPicker value={deliverForm.data.paid_by} onChange={(value) => deliverForm.setData('paid_by', value)} />
                        )}
                        <dl className="space-y-1 rounded-lg bg-gray-50 p-3 text-sm">
                            <div className="flex justify-between"><dt className="text-gray-600">Order total</dt><dd className="font-mono">{money(delivering.total)}</dd></div>
                            <div className="flex justify-between"><dt className="text-gray-600">Advance + paid now</dt><dd className="font-mono">{money(paidAtDelivery)}</dd></div>
                            <div className="flex justify-between border-t border-gray-200 pt-1 font-semibold"><dt>Due after delivery</dt><dd className={`font-mono ${dueAfter > 0 ? 'text-rose-600' : 'text-emerald-700'}`}>{money(dueAfter)}</dd></div>
                        </dl>
                        <div className="flex justify-end gap-2">
                            <SecondaryButton type="button" onClick={() => setDelivering(null)}>Cancel</SecondaryButton>
                            <PrimaryButton type="submit" disabled={deliverForm.processing}>{deliverForm.processing ? 'Delivering…' : 'Deliver & create invoice'}</PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
