import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'react-hot-toast';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import PaidByPicker from '@/Components/PaidByPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import { FaMoneyBillWave, FaChevronLeft, FaChevronRight, FaArrowLeft, FaTrash, FaInfoCircle } from 'react-icons/fa';
import { payLabel } from '@/lib/pay';

const inr = (n) => `${Number(n) < 0 ? '-' : ''}₹${Math.abs(Number(n || 0)).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

const today = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const shiftMonth = (month, delta) => {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(y, m - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

/** Amount still to pay for a payment type, used to pre-fill the Pay form. */
function suggested(row, type) {
    // Salary also clears anything unpaid from earlier months.
    if (type === 'salary' && row.salary_due !== null) return Math.max(0, row.previous_balance + row.salary_due - row.salary_paid - row.advance);
    if (type === 'salary' && row.previous_balance > 0) return row.previous_balance;
    if (type === 'commission') return Math.max(0, row.commission_due - row.commission_paid);
    return 0;
}

/**
 * This month's full cost of one person, and how it looks after the payment being entered.
 * Mirrors StaffPayService: cost = salary earned + commission + bonus; advance is part of salary.
 */
function CostBreakdown({ row, type, amount }) {
    const daily = row.salary_type === 'daily';
    const salaryNow = row.salary_earned;
    const salaryAfter = daily && type === 'salary' ? salaryNow + amount : salaryNow;
    const bonusAfter = row.bonus + (type === 'bonus' ? amount : 0);
    const costAfter = salaryAfter + row.commission_due + bonusAfter;
    const paidAfter = row.total_paid + amount;
    const balanceAfter = Math.round((row.previous_balance + costAfter - paidAfter) * 100) / 100;

    const line = (label, now, after, strong = false) => (
        <tr className={strong ? 'font-bold border-t border-gray-300' : ''}>
            <td className="py-1 pr-2 text-gray-700">{label}</td>
            <td className="py-1 px-2 text-right font-mono text-gray-500">{inr(now)}</td>
            <td className="py-1 pl-2 text-right font-mono text-gray-900">{inr(after)}</td>
        </tr>
    );

    return (
        <div className="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs">
            <table className="w-full">
                <thead>
                    <tr className="text-[10px] uppercase text-gray-500">
                        <th className="text-left font-semibold pb-1">{row.name}: this month</th>
                        <th className="text-right font-semibold pb-1 px-2">Now</th>
                        <th className="text-right font-semibold pb-1 pl-2">After this payment</th>
                    </tr>
                </thead>
                <tbody>
                    {line(daily ? 'Salary (days paid)' : 'Salary', salaryNow, salaryAfter)}
                    {line('Commission', row.commission_due, row.commission_due)}
                    {line('Bonus', row.bonus, bonusAfter)}
                    {line('Total cost', row.total_cost, costAfter, true)}
                    {line('Paid this month (incl. advance)', row.total_paid, paidAfter)}
                    {row.previous_balance !== 0 && line('Unpaid from earlier months', row.previous_balance, row.previous_balance)}
                    <tr className="font-bold border-t border-gray-300">
                        <td className="py-1 pr-2 text-gray-700">Total to pay</td>
                        <td className="py-1 px-2 text-right font-mono text-gray-500">{inr(row.balance)}</td>
                        <td className={`py-1 pl-2 text-right font-mono ${balanceAfter < 0 ? 'text-red-600' : balanceAfter > 0 ? 'text-amber-700' : 'text-emerald-700'}`}>
                            {inr(balanceAfter)}
                        </td>
                    </tr>
                </tbody>
            </table>
            {balanceAfter < 0 && <p className="text-red-600 mt-1">This pays more than {row.name} has earned this month.</p>}
        </div>
    );
}

export default function StaffPay({ statement, paymentTypes }) {
    const { month, label, rows, payments, totals } = statement;
    const [paying, setPaying] = useState(null);
    const [days, setDays] = useState('');
    const [confirmDelete, setConfirmDelete] = useState(null);

    const form = useForm({ user_id: '', type: 'salary', period: month, payment_date: today(), amount: '', note: '', paid_by: 'cash' });

    const goTo = (m) => router.get(route('staff.pay'), { month: m }, { preserveState: false });

    const openPay = (row) => {
        const type = row.salary_type !== 'none' ? 'salary' : row.commission_type !== 'none' ? 'commission' : 'bonus';
        const amount = suggested(row, type);
        setPaying(row);
        setDays('');
        form.clearErrors();
        form.setData({ user_id: row.id, type, period: month, payment_date: today(), amount: amount > 0 ? String(amount) : '', note: '', paid_by: 'cash' });
    };

    const changeType = (type) => {
        const amount = suggested(paying, type);
        form.setData({ ...form.data, type, amount: amount > 0 ? String(amount) : '' });
        setDays('');
    };

    // Daily wage: days × rate fills the amount and the note.
    const changeDays = (value) => {
        setDays(value);
        const n = Number(value);
        if (n > 0) {
            form.setData({ ...form.data, amount: String(Math.round(n * paying.salary_amount * 100) / 100), note: `${n} day${n === 1 ? '' : 's'}` });
        }
    };

    const submitPay = (e) => {
        e.preventDefault();
        form.post(route('staff.pay.store'), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Payment recorded and added to overheads');
                setPaying(null);
            },
        });
    };

    const deletePayment = (id) => {
        router.delete(route('staff.pay.destroy', id), {
            preserveScroll: true,
            onSuccess: () => toast.success('Payment deleted'),
            onFinish: () => setConfirmDelete(null),
        });
    };

    const hasPaySetup = rows.some((r) => r.salary_type !== 'none' || r.commission_type !== 'none');

    return (
        <AuthenticatedLayout header="Salary & Commission">
            <Head title="Salary & Commission" />

            <div className="py-8 space-y-6 w-full mx-auto sm:px-6 lg:px-8">
                {/* Header + month switcher */}
                <div className="bg-white p-6 rounded-2xl border border-gray-200 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4 border-l-4 border-l-emerald-600">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 flex items-center">
                            <FaMoneyBillWave className="mr-3 text-emerald-600" /> Salary & Commission
                        </h1>
                        <p className="text-sm text-gray-500 mt-1">
                            What each staff member earned in <strong className="text-gray-700">{label}</strong>, what you paid, and what is left.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href={route('staff.index')} className="text-sm text-gray-600 hover:text-indigo-600 flex items-center mr-2">
                            <FaArrowLeft className="mr-1" /> Staff
                        </Link>
                        <button type="button" onClick={() => goTo(shiftMonth(month, -1))} className="p-2 rounded-lg border border-gray-200 hover:bg-gray-50" title="Previous month">
                            <FaChevronLeft />
                        </button>
                        <input
                            type="month"
                            value={month}
                            onChange={(e) => e.target.value && goTo(e.target.value)}
                            className="border-gray-300 rounded-md text-sm py-1.5 shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                        />
                        <button type="button" onClick={() => goTo(shiftMonth(month, 1))} className="p-2 rounded-lg border border-gray-200 hover:bg-gray-50" title="Next month">
                            <FaChevronRight />
                        </button>
                    </div>
                </div>

                {!hasPaySetup && (
                    <div className="bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-xl p-4 flex items-start">
                        <FaInfoCircle className="mr-2 mt-0.5 shrink-0" />
                        <span>
                            No salary or commission is set up yet. Open <Link href={route('staff.index')} className="font-semibold underline">Staff</Link>,
                            edit a staff member and fill in <em>Salary & Commission</em>.
                        </span>
                    </div>
                )}

                {/* Totals */}
                <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
                    {[
                        ['Total Staff Cost', totals.total_cost, 'text-gray-900', 'Salary + commission + bonus'],
                        ['Salary Due', totals.salary_due, 'text-gray-900', 'Monthly salaries'],
                        ['Commission Earned', totals.commission_due, 'text-indigo-700', 'On sales credited to each person'],
                        ['Paid This Month', totals.total_paid, 'text-emerald-700', 'Included in overheads'],
                        ['Balance to Pay', totals.balance, totals.balance > 0 ? 'text-amber-700' : 'text-gray-900',
                            totals.previous_balance > 0 ? `incl. ${inr(totals.previous_balance)} from earlier months` : 'Salary + commission - paid'],
                    ].map(([title, value, colour, hint]) => (
                        <div key={title} className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                            <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider block">{title}</span>
                            <h3 className={`text-2xl font-bold mt-1 ${colour}`}>{inr(value)}</h3>
                            <span className="text-[11px] text-gray-400 mt-1 block">{hint}</span>
                        </div>
                    ))}
                </div>

                {/* Statement */}
                <div className="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                    <div className="p-5 border-b border-gray-100">
                        <h2 className="text-base font-bold text-gray-800">Statement for {label}</h2>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm min-w-max">
                            <thead>
                                <tr className="bg-gray-50 text-xs uppercase font-extrabold text-gray-500 border-b border-gray-200">
                                    <th className="py-3 px-4">Staff</th>
                                    <th className="py-3 px-4">Their Sales</th>
                                    <th className="py-3 px-4 text-right">Salary Due</th>
                                    <th className="py-3 px-4 text-right">Commission</th>
                                    <th className="py-3 px-4 text-right">Total Cost</th>
                                    <th className="py-3 px-4 text-right">Paid</th>
                                    <th className="py-3 px-4 text-right">Balance</th>
                                    <th className="py-3 px-4 text-right"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {rows.length === 0 && (
                                    <tr><td colSpan="8" className="py-8 text-center text-gray-500">No staff yet.</td></tr>
                                )}
                                {rows.map((r) => (
                                    <tr key={r.id} className="hover:bg-gray-50/70 align-top">
                                        <td className="py-3 px-4">
                                            <span className="font-bold text-gray-900 block">{r.name}</span>
                                            <span className="text-xs text-gray-500">{payLabel(r) || 'Pay not set'}</span>
                                        </td>
                                        <td className="py-3 px-4 text-xs text-gray-700">
                                            {r.commission_scope === 'all' && <span className="block font-semibold text-indigo-700">All shop sales</span>}
                                            {r.sales_count > 0 ? (
                                                <>
                                                    <span className="block">{r.sales_count} item{r.sales_count === 1 ? '' : 's'} · {inr(r.sales_revenue)}</span>
                                                    <span className="text-gray-400">profit {inr(r.sales_profit)}</span>
                                                </>
                                            ) : (
                                                <span className="text-gray-400">No sales</span>
                                            )}
                                        </td>
                                        <td className="py-3 px-4 text-right font-mono">
                                            {r.salary_type === 'daily' ? (
                                                <span className="text-xs text-gray-500">{inr(r.salary_amount)}/day</span>
                                            ) : r.salary_due === null ? '–' : inr(r.salary_due)}
                                        </td>
                                        <td className="py-3 px-4 text-right font-mono text-indigo-700">
                                            {r.commission_type === 'none' ? '–' : inr(r.commission_due)}
                                        </td>
                                        <td className="py-3 px-4 text-right font-mono font-semibold text-gray-900">
                                            {inr(r.total_cost)}
                                            {r.bonus > 0 && <span className="block text-[11px] text-gray-400 font-sans font-normal">incl. bonus</span>}
                                        </td>
                                        <td className="py-3 px-4 text-right font-mono text-emerald-700">
                                            {inr(r.total_paid)}
                                            {(r.advance > 0 || r.bonus > 0) && (
                                                <span className="block text-[11px] text-gray-400 font-sans">
                                                    {r.advance > 0 && `incl. advance ${inr(r.advance)}`}
                                                    {r.advance > 0 && r.bonus > 0 && ', '}
                                                    {r.bonus > 0 && `bonus ${inr(r.bonus)}`}
                                                </span>
                                            )}
                                        </td>
                                        <td className={`py-3 px-4 text-right font-mono font-bold ${r.balance > 0 ? 'text-amber-700' : r.balance < 0 ? 'text-red-600' : 'text-gray-500'}`}>
                                            {inr(r.balance)}
                                            {r.previous_balance !== 0 && (
                                                <span className="block text-[11px] font-sans font-normal text-gray-500">
                                                    {r.previous_balance > 0 ? `incl. ${inr(r.previous_balance)} unpaid earlier` : `${inr(-r.previous_balance)} overpaid earlier`}
                                                </span>
                                            )}
                                            {r.balance < 0 && <span className="block text-[11px] font-sans font-normal">overpaid</span>}
                                        </td>
                                        <td className="py-3 px-4 text-right">
                                            <button
                                                type="button"
                                                onClick={() => openPay(r)}
                                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-1.5 rounded-md"
                                            >
                                                Pay
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="px-5 py-3 text-[11px] text-gray-500 border-t border-gray-100">
                        Commission counts sales with that person as <strong>Sold by</strong>: their own logged-in sales, or sales where you chose them.
                        Sales with no Sold by (including all sales from before this feature) are the owner's. Change it in Sales → view → Sold by.
                        “All shop sales” means an owner's or partner's commission counts every sale, whoever made it.
                        Advances are deducted from the balance. Daily wages are entered as days worked when you pay.
                        Anything not paid is carried forward to the next month, counting from each person's <em>Pay from</em> month (Staff → edit).
                    </p>
                </div>

                {/* Payments this month */}
                <div className="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                    <div className="p-5 border-b border-gray-100">
                        <h2 className="text-base font-bold text-gray-800">Payments for {label}</h2>
                    </div>
                    {payments.length === 0 ? (
                        <p className="p-6 text-sm text-gray-500 text-center">No payments recorded for this month.</p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="bg-gray-50 text-xs uppercase font-extrabold text-gray-500 border-b border-gray-200">
                                        <th className="py-3 px-4">Date</th>
                                        <th className="py-3 px-4">Staff</th>
                                        <th className="py-3 px-4">Type</th>
                                        <th className="py-3 px-4">Note</th>
                                        <th className="py-3 px-4 text-right">Amount</th>
                                        <th className="py-3 px-4"></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {payments.map((p) => (
                                        <tr key={p.id}>
                                            <td className="py-2.5 px-4 font-mono text-xs text-gray-600">{p.payment_date}</td>
                                            <td className="py-2.5 px-4 font-semibold text-gray-900">{p.staff_name}</td>
                                            <td className="py-2.5 px-4">{p.type_label}</td>
                                            <td className="py-2.5 px-4 text-gray-500 text-xs">{p.note}</td>
                                            <td className="py-2.5 px-4 text-right font-mono font-bold">{inr(p.amount)}</td>
                                            <td className="py-2.5 px-4 text-right whitespace-nowrap">
                                                {confirmDelete === p.id ? (
                                                    <>
                                                        <button type="button" onClick={() => deletePayment(p.id)} className="text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 px-2 py-1 rounded mr-1">Delete</button>
                                                        <button type="button" onClick={() => setConfirmDelete(null)} className="text-xs text-gray-600 px-2 py-1">Cancel</button>
                                                    </>
                                                ) : (
                                                    <button type="button" onClick={() => setConfirmDelete(p.id)} className="p-1.5 text-rose-600 hover:bg-rose-50 rounded" title="Delete payment (also removes it from overheads)">
                                                        <FaTrash />
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>

            {/* Pay modal */}
            <Modal show={!!paying} onClose={() => setPaying(null)}>
                {paying && (
                    <form onSubmit={submitPay} className="p-6 space-y-4">
                        <h2 className="text-lg font-bold text-gray-900 flex items-center">
                            <FaMoneyBillWave className="mr-2 text-emerald-600" /> Pay {paying.name}
                        </h2>
                        <p className="text-xs text-gray-500">For {label}. This payment is also added to your overhead costs, so the P&L includes it.</p>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <InputLabel htmlFor="pay_type" value="Payment type" />
                                <select
                                    id="pay_type"
                                    value={form.data.type}
                                    onChange={(e) => changeType(e.target.value)}
                                    className="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-2xs text-sm"
                                >
                                    {paymentTypes.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                                </select>
                                <InputError message={form.errors.type} className="mt-1" />
                            </div>
                            <div>
                                <InputLabel htmlFor="pay_date" value="Paid on" />
                                <TextInput id="pay_date" type="date" className="mt-1 block w-full text-sm" value={form.data.payment_date} onChange={(e) => form.setData('payment_date', e.target.value)} required />
                                <InputError message={form.errors.payment_date} className="mt-1" />
                            </div>
                        </div>

                        {form.data.type === 'salary' && paying.salary_type === 'daily' && (
                            <div>
                                <InputLabel htmlFor="pay_days" value={`Days worked (× ${inr(paying.salary_amount)}/day)`} />
                                <TextInput id="pay_days" type="number" min="0" step="0.5" className="mt-1 block w-full text-sm" value={days} onChange={(e) => changeDays(e.target.value)} />
                            </div>
                        )}

                        <PaidByPicker value={form.data.paid_by} onChange={(value) => form.setData('paid_by', value)} />

                        <div>
                            <InputLabel htmlFor="pay_amount" value="Amount (₹)" />
                            <TextInput id="pay_amount" type="number" min="0.01" step="0.01" className="mt-1 block w-full text-sm" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} required />
                            <InputError message={form.errors.amount} className="mt-1" />
                            {suggested(paying, form.data.type) > 0 && (
                                <p className="text-[11px] text-gray-500 mt-1">Left to pay for {form.data.type}: {inr(suggested(paying, form.data.type))}</p>
                            )}
                        </div>

                        <CostBreakdown row={paying} type={form.data.type} amount={Number(form.data.amount) || 0} />

                        <div>
                            <InputLabel htmlFor="pay_note" value="Note (optional)" />
                            <TextInput id="pay_note" type="text" maxLength={150} className="mt-1 block w-full text-sm" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} placeholder="e.g. paid in cash" />
                            <InputError message={form.errors.note} className="mt-1" />
                        </div>

                        <div className="flex justify-end gap-3 pt-4 border-t border-gray-100">
                            <SecondaryButton type="button" onClick={() => setPaying(null)}>Cancel</SecondaryButton>
                            <PrimaryButton disabled={form.processing} className="bg-emerald-600 hover:bg-emerald-700">Record Payment</PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
