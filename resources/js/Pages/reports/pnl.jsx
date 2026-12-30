import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { FaChartLine, FaArrowUp, FaArrowDown, FaReceipt, FaBoxes, FaCalculator, FaFilePdf, FaFileExcel, FaBalanceScale, FaWallet, FaCalendarAlt } from 'react-icons/fa';
import { isLoose, formatQty } from '@/lib/units';

const toLocalDate = (d) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const money = (n) => `${Number(n) < 0 ? '-' : ''}₹${Math.abs(Number(n || 0)).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

/**
 * "+12.5% vs prev" badge. For costs a rise is bad, so `costLike` flips the colour.
 * `change` is null when the previous period was zero (nothing to compare).
 */
function ChangeBadge({ change, costLike = false, light = false }) {
    if (change === null || change === undefined) {
        return <span className={`text-[11px] ${light ? 'text-white/70' : 'text-gray-400'}`}>no previous data</span>;
    }
    const up = change > 0;
    const good = change === 0 ? null : costLike ? !up : up;
    const colour = light
        ? 'text-white'
        : good === null ? 'text-gray-500' : good ? 'text-emerald-600' : 'text-red-600';
    return (
        <span className={`text-[11px] font-semibold inline-flex items-center ${colour}`}>
            {up ? <FaArrowUp className="mr-0.5" size={9} /> : change < 0 ? <FaArrowDown className="mr-0.5" size={9} /> : null}
            {up ? '+' : ''}{change}% vs prev
        </span>
    );
}

export default function PnLReport({ filters, summary, comparison, monthly = [], productPerformance, overheadCosts, stockLosses = [] }) {
    const [startDate, setStartDate] = useState(filters.start_date);
    const [endDate, setEndDate] = useState(filters.end_date);

    const handleFilterSubmit = (e) => {
        e.preventDefault();
        router.get(
            route('reports.pnl'),
            { start_date: startDate, end_date: endDate },
            { preserveState: true }
        );
    };

    const handlePresetChange = (preset) => {
        const today = new Date();
        let start = new Date();
        let end = new Date();

        if (preset === 'today') {
            // today
        } else if (preset === 'this_month') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
            end = new Date(today.getFullYear(), today.getMonth() + 1, 0);
        } else if (preset === 'last_30') {
            start.setDate(today.getDate() - 30);
        } else if (preset === 'this_year') {
            start = new Date(today.getFullYear(), 0, 1);
            end = new Date(today.getFullYear(), 11, 31);
        }

        // Format in local time. toISOString() converts to UTC, which in India (UTC+5:30)
        // turns local midnight into the previous day: "This Year" became 31 Dec – 30 Dec.
        const formattedStart = toLocalDate(start);
        const formattedEnd = toLocalDate(end);

        setStartDate(formattedStart);
        setEndDate(formattedEnd);

        router.get(
            route('reports.pnl'),
            { start_date: formattedStart, end_date: formattedEnd },
            { preserveState: true }
        );
    };

    const goToPeriod = (start, end) => {
        setStartDate(start);
        setEndDate(end);
        router.get(route('reports.pnl'), { start_date: start, end_date: end }, { preserveState: true });
    };

    // Uses the period actually shown (filters), not unsaved edits in the date inputs.
    const pdfUrl = route('reports.pnl.pdf', { start_date: filters.start_date, end_date: filters.end_date });
    const excelUrl = route('reports.pnl.excel', { start_date: filters.start_date, end_date: filters.end_date });

    const isProfit = summary.netProfit >= 0;
    const changes = comparison?.changes || {};
    const maxMonthRevenue = Math.max(1, ...monthly.map((m) => m.totalRevenue));
    const maxMonthNet = Math.max(1, ...monthly.map((m) => Math.abs(m.netProfit)));

    return (
        <AuthenticatedLayout header="Profit & Loss Statement">
            <Head title="Profit & Loss Report" />

            <div className="mx-auto w-full sm:px-6 lg:px-8 py-6">
                {/* Header & Date Filter Bar */}
                <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm mb-6 print:hidden">
                    <div className="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900 flex items-center">
                                <FaChartLine className="mr-2 text-indigo-600" /> Profit & Loss Statement
                            </h1>
                            <p className="text-xs text-gray-500 mt-0.5">
                                Financial performance report from {startDate} to {endDate}
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3 w-full lg:w-auto">
                            {/* Preset Buttons */}
                            <div className="inline-flex rounded-md shadow-sm border border-gray-200 bg-gray-50 p-1">
                                <button
                                    type="button"
                                    onClick={() => handlePresetChange('this_month')}
                                    className="px-3 py-1 text-xs font-semibold rounded text-gray-700 hover:bg-white hover:shadow-xs transition-all"
                                >
                                    This Month
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handlePresetChange('last_30')}
                                    className="px-3 py-1 text-xs font-semibold rounded text-gray-700 hover:bg-white hover:shadow-xs transition-all"
                                >
                                    Last 30 Days
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handlePresetChange('this_year')}
                                    className="px-3 py-1 text-xs font-semibold rounded text-gray-700 hover:bg-white hover:shadow-xs transition-all"
                                >
                                    This Year
                                </button>
                            </div>

                            {/* Custom Date Form */}
                            <form onSubmit={handleFilterSubmit} className="flex items-center space-x-2">
                                <input
                                    type="date"
                                    className="border-gray-300 rounded-md text-xs py-1.5 shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                    value={startDate}
                                    onChange={(e) => setStartDate(e.target.value)}
                                />
                                <span className="text-xs text-gray-400">to</span>
                                <input
                                    type="date"
                                    className="border-gray-300 rounded-md text-xs py-1.5 shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                    value={endDate}
                                    onChange={(e) => setEndDate(e.target.value)}
                                />
                                <button
                                    type="submit"
                                    className="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold px-3 py-2 rounded-md transition-colors shadow-sm"
                                >
                                    Apply
                                </button>
                            </form>

                            <a
                                href={pdfUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="bg-red-600 hover:bg-red-700 text-white text-xs font-semibold px-3 py-2 rounded-md flex items-center transition-colors shadow-sm"
                                title="Open this report as a PDF in a new tab (download it from there)"
                            >
                                <FaFilePdf className="mr-1.5" /> View PDF
                            </a>
                            <a
                                href={excelUrl}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3 py-2 rounded-md flex items-center transition-colors shadow-sm"
                                title="Download this report as an Excel file (.xlsx)"
                            >
                                <FaFileExcel className="mr-1.5" /> Excel
                            </a>
                        </div>
                    </div>
                </div>

                {/* Print Title Header (only visible on print) */}
                <div className="hidden print:block mb-6 text-center border-b pb-4">
                    <h1 className="text-3xl font-bold text-gray-900">Profit & Loss Statement</h1>
                    <p className="text-sm text-gray-600 mt-1">Period: {startDate} to {endDate}</p>
                </div>

                {/* 5 Executive Financial Summary Cards */}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
                    {/* Revenue Card */}
                    <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                        <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider block">Total Revenue</span>
                        <h3 className="text-2xl font-bold text-gray-900 mt-1">₹{summary.totalRevenue.toLocaleString()}</h3>
                        <span className="text-[11px] text-gray-400 mt-1 block">Gross Sales Inflow</span>
                        <ChangeBadge change={changes.totalRevenue} />
                    </div>

                    {/* COGS Card */}
                    <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                        <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider block">COGS (Stock Cost)</span>
                        <h3 className="text-2xl font-bold text-amber-700 mt-1">₹{summary.totalCogs.toLocaleString()}</h3>
                        <span className="text-[11px] text-gray-400 mt-1 block">Cost of Goods Sold</span>
                        <ChangeBadge change={changes.totalCogs} costLike />
                    </div>

                    {/* Gross Profit Card */}
                    <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                        <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider block">Gross Profit</span>
                        <h3 className="text-2xl font-bold text-indigo-700 mt-1">₹{summary.grossProfit.toLocaleString()}</h3>
                        <span className="text-[11px] text-indigo-600 font-medium mt-1 block">Gross Margin: {summary.grossMargin}%</span>
                        <ChangeBadge change={changes.grossProfit} />
                    </div>

                    {/* Overhead Costs Card */}
                    <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                        <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider block">Overhead Costs</span>
                        <h3 className="text-2xl font-bold text-red-600 mt-1">₹{summary.totalOverhead.toLocaleString()}</h3>
                        <span className="text-[11px] text-gray-400 mt-1 block">Operating Expenses</span>
                        <ChangeBadge change={changes.totalOverhead} costLike />
                    </div>

                    {/* Net Profit / Loss Card */}
                    <div className={`p-5 rounded-xl border shadow-sm text-white ${isProfit ? 'bg-gradient-to-br from-emerald-600 to-emerald-800 border-emerald-500' : 'bg-gradient-to-br from-red-600 to-red-800 border-red-500'}`}>
                        <span className="text-xs font-semibold text-emerald-100 uppercase tracking-wider block">Net Profit / Loss</span>
                        <h3 className="text-2xl font-extrabold mt-1 flex items-center">
                            {isProfit ? <FaArrowUp className="mr-1 text-emerald-200" size={18} /> : <FaArrowDown className="mr-1 text-red-200" size={18} />}
                            ₹{Math.abs(summary.netProfit).toLocaleString()}
                        </h3>
                        <span className="text-[11px] text-emerald-100 font-medium mt-1 block">Net Margin: {summary.netMargin}%</span>
                        <ChangeBadge change={changes.netProfit} light />
                    </div>
                </div>

                {/* Structured Financial Statement */}
                <div className="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden">
                    <div className="p-5 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
                        <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                            <FaCalculator className="mr-2 text-indigo-600" /> Income Statement Summary
                        </h2>
                        <span className="text-xs font-mono text-gray-500">{startDate} ~ {endDate}</span>
                    </div>

                    <div className="p-5">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="border-b border-gray-200 text-xs font-semibold uppercase text-gray-500">
                                    <th className="py-3 px-4">Line Item</th>
                                    <th className="py-3 px-4 text-right">Amount (₹)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 text-sm">
                                <tr className="hover:bg-gray-50">
                                    <td className="py-3 px-4 font-semibold text-gray-900">Total Sales Revenue (Inflow)</td>
                                    <td className="py-3 px-4 font-mono font-bold text-emerald-700 text-right">₹{summary.totalRevenue.toLocaleString()}</td>
                                </tr>
                                <tr className="hover:bg-gray-50">
                                    <td className="py-3 px-4 text-gray-700 pl-8">Less: Cost of Goods Sold (COGS)</td>
                                    <td className="py-3 px-4 font-mono text-red-600 text-right">- ₹{summary.totalCogs.toLocaleString()}</td>
                                </tr>
                                <tr className="bg-indigo-50/50 font-bold border-t border-b border-indigo-100">
                                    <td className="py-3 px-4 text-indigo-950">Gross Operating Profit</td>
                                    <td className="py-3 px-4 font-mono text-indigo-700 text-right">₹{summary.grossProfit.toLocaleString()}</td>
                                </tr>
                                <tr className="hover:bg-gray-50">
                                    <td className="py-3 px-4 text-gray-700 pl-8">Less: Dokan Overhead & Operational Costs</td>
                                    <td className="py-3 px-4 font-mono text-red-600 text-right">- ₹{summary.totalOverhead.toLocaleString()}</td>
                                </tr>
                                {summary.damagedStockLoss > 0 && (
                                    <tr className="hover:bg-gray-50">
                                        <td className="py-3 px-4 text-rose-700 pl-8 flex items-center justify-between">
                                            <span>Less: Damaged, Expired & Lost Stock Loss</span>
                                            <span className="text-xs text-rose-500 font-normal">Inventory Shrinkage</span>
                                        </td>
                                        <td className="py-3 px-4 font-mono text-rose-600 text-right">- ₹{summary.damagedStockLoss.toLocaleString()}</td>
                                    </tr>
                                )}
                                <tr className={`font-extrabold text-base border-t-2 border-b-2 ${isProfit ? 'bg-emerald-50 text-emerald-950 border-emerald-300' : 'bg-red-50 text-red-950 border-red-300'}`}>
                                    <td className="py-4 px-4 uppercase tracking-wider">Net Profit / (Loss)</td>
                                    <td className={`py-4 px-4 font-mono text-right ${isProfit ? 'text-emerald-700' : 'text-red-700'}`}>
                                        ₹{summary.netProfit.toLocaleString()}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Cash View: profit on paper vs money actually received */}
                <div className="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden break-inside-avoid">
                    <div className="p-5 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
                        <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                            <FaWallet className="mr-2 text-indigo-600" /> Cash View: Collected vs Due
                        </h2>
                        {summary.due > 0 && (
                            <Link href={route('sales.due')} className="text-xs font-semibold text-indigo-600 hover:underline print:hidden">
                                See due invoices →
                            </Link>
                        )}
                    </div>
                    <div className="p-5">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                            <div>
                                <span className="text-xs font-semibold text-gray-500 uppercase block">Collected</span>
                                <span className="text-xl font-bold text-emerald-700">{money(summary.collected)}</span>
                                <span className="block"><ChangeBadge change={changes.collected} /></span>
                            </div>
                            <div>
                                <span className="text-xs font-semibold text-gray-500 uppercase block">Still Due from Customers</span>
                                <span className="text-xl font-bold text-amber-700">{money(summary.due)}</span>
                                <span className="block"><ChangeBadge change={changes.due} costLike /></span>
                            </div>
                            <div>
                                <span className="text-xs font-semibold text-gray-500 uppercase block">Profit if Dues Are Never Paid</span>
                                <span className={`text-xl font-bold ${summary.cashNetProfit >= 0 ? 'text-gray-900' : 'text-red-700'}`}>
                                    {money(summary.cashNetProfit)}
                                </span>
                                <span className="text-[11px] text-gray-400 block">Net profit minus dues</span>
                            </div>
                        </div>
                        <div className="w-full h-3 bg-amber-100 rounded-full overflow-hidden">
                            <div className="h-3 bg-emerald-500" style={{ width: `${Math.min(100, summary.collectedPercent)}%` }} />
                        </div>
                        <p className="text-xs text-gray-500 mt-2">
                            {summary.collectedPercent}% of this period's sales collected so far.
                            {summary.due > summary.netProfit && summary.due > 0 && (
                                <span className="text-red-600 font-semibold"> Your dues are bigger than your profit. Collect before you sell more on credit.</span>
                            )}
                        </p>
                    </div>
                </div>

                {/* Comparison with the previous period */}
                {comparison && (
                    <div className="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden break-inside-avoid">
                        <div className="p-5 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
                            <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                                <FaBalanceScale className="mr-2 text-indigo-600" /> Compared with Previous Period
                            </h2>
                            <span className="text-xs font-mono text-gray-500">prev: {comparison.start_date} ~ {comparison.end_date}</span>
                        </div>
                        <div className="p-5 overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-gray-200 text-xs font-semibold uppercase text-gray-500">
                                        <th className="py-2 px-4">Line Item</th>
                                        <th className="py-2 px-4 text-right">This Period</th>
                                        <th className="py-2 px-4 text-right">Previous</th>
                                        <th className="py-2 px-4 text-right">Change</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {[
                                        ['Revenue', 'totalRevenue', false],
                                        ['Cost of Goods Sold', 'totalCogs', true],
                                        ['Gross Profit', 'grossProfit', false],
                                        ['Overheads', 'totalOverhead', true],
                                        ['Stock Loss', 'damagedStockLoss', true],
                                        ['Net Profit', 'netProfit', false],
                                        ['Collected', 'collected', false],
                                        ['Due', 'due', true],
                                    ].map(([label, key, costLike]) => (
                                        <tr key={key} className={key === 'netProfit' ? 'font-bold bg-gray-50' : ''}>
                                            <td className="py-2 px-4 text-gray-800">{label}</td>
                                            <td className="py-2 px-4 text-right font-mono">{money(summary[key])}</td>
                                            <td className="py-2 px-4 text-right font-mono text-gray-500">{money(comparison.summary[key])}</td>
                                            <td className="py-2 px-4 text-right"><ChangeBadge change={changes[key]} costLike={costLike} /></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* Month-by-month: is the business growing or shrinking? */}
                {monthly.length > 0 && (
                    <div className="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden break-inside-avoid">
                        <div className="p-5 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
                            <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                                <FaCalendarAlt className="mr-2 text-indigo-600" /> Month by Month (last 12 months)
                            </h2>
                            <span className="text-xs text-gray-500 print:hidden">Click a month to open it</span>
                        </div>
                        <div className="p-5 overflow-x-auto">
                            {/* Simple bars: revenue (grey) and net profit (green/red) per month */}
                            <div className="flex items-end gap-2 h-32 mb-2 min-w-max">
                                {monthly.map((m) => (
                                    <button
                                        key={m.month}
                                        type="button"
                                        onClick={() => goToPeriod(m.start_date, m.end_date)}
                                        className="flex items-end gap-0.5 w-14 h-full group"
                                        title={`${m.label}: revenue ${money(m.totalRevenue)}, net ${money(m.netProfit)}`}
                                    >
                                        <div className="w-1/2 bg-gray-300 group-hover:bg-gray-400 rounded-t" style={{ height: `${(m.totalRevenue / maxMonthRevenue) * 100}%` }} />
                                        <div
                                            className={`w-1/2 rounded-t ${m.netProfit >= 0 ? 'bg-emerald-500' : 'bg-red-500'}`}
                                            style={{ height: `${(Math.abs(m.netProfit) / maxMonthNet) * 100}%` }}
                                        />
                                    </button>
                                ))}
                            </div>
                            <div className="flex gap-4 text-[11px] text-gray-500 mb-4">
                                <span className="flex items-center"><span className="w-3 h-3 bg-gray-300 mr-1 rounded-sm" /> Revenue</span>
                                <span className="flex items-center"><span className="w-3 h-3 bg-emerald-500 mr-1 rounded-sm" /> Net profit</span>
                                <span className="flex items-center"><span className="w-3 h-3 bg-red-500 mr-1 rounded-sm" /> Net loss</span>
                            </div>

                            <table className="w-full text-xs min-w-max border rounded-lg overflow-hidden">
                                <thead>
                                    <tr className="bg-gray-100 font-medium text-gray-900 uppercase">
                                        <th className="py-2 px-3 text-left">Line Item</th>
                                        {monthly.map((m) => (
                                            <th key={m.month} className="py-2 px-3 text-right">
                                                <button type="button" onClick={() => goToPeriod(m.start_date, m.end_date)} className="hover:text-indigo-600 hover:underline">
                                                    {m.label}
                                                </button>
                                            </th>
                                        ))}
                                        <th className="py-2 px-3 text-right">12-Month Total</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 font-mono">
                                    {[
                                        ['Revenue', 'totalRevenue', 'text-gray-900'],
                                        ['COGS', 'totalCogs', 'text-gray-600'],
                                        ['Gross Profit', 'grossProfit', 'text-indigo-700'],
                                        ['Overheads', 'totalOverhead', 'text-gray-600'],
                                        ['Stock Loss', 'damagedStockLoss', 'text-gray-600'],
                                        ['Net Profit', 'netProfit', ''],
                                        ['Due', 'due', 'text-amber-700'],
                                    ].map(([label, key, colour]) => {
                                        const total = monthly.reduce((s, m) => s + m[key], 0);
                                        const isNet = key === 'netProfit';
                                        return (
                                            <tr key={key} className={isNet ? 'font-bold bg-gray-50' : ''}>
                                                <td className="py-2 px-3 font-sans text-gray-800">{label}</td>
                                                {monthly.map((m) => (
                                                    <td key={m.month} className={`py-2 px-3 text-right ${isNet ? (m[key] >= 0 ? 'text-emerald-700' : 'text-red-700') : colour}`}>
                                                        {m[key] === 0 ? '–' : money(m[key])}
                                                    </td>
                                                ))}
                                                <td className={`py-2 px-3 text-right font-bold ${isNet ? (total >= 0 ? 'text-emerald-700' : 'text-red-700') : colour}`}>
                                                    {money(total)}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* Product Profitability Breakdown */}
                <div className="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 overflow-hidden">
                    <div className="p-5 border-b border-gray-200 bg-gray-50">
                        <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                            <FaBoxes className="mr-2 text-indigo-600" /> Product Performance & Profitability
                        </h2>
                    </div>

                    <div className="p-5 overflow-x-auto">
                        {productPerformance.length === 0 ? (
                            <p className="text-sm text-gray-500 text-center py-6">No sales recorded for the selected period.</p>
                        ) : (
                            <table className="w-full text-left text-sm min-w-max border rounded-lg overflow-hidden">
                                <thead>
                                    <tr className="bg-gray-100 text-xs font-medium text-gray-900 uppercase">
                                        <th className="py-3 px-4">#</th>
                                        <th className="py-3 px-4">Product Name & Description</th>
                                        <th className="py-3 px-4 text-center">Packet Size</th>
                                        <th className="py-3 px-4 text-right">Packets Sold</th>
                                        <th className="py-3 px-4 text-right">Revenue (₹)</th>
                                        <th className="py-3 px-4 text-right">Cost (₹)</th>
                                        <th className="py-3 px-4 text-right">Gross Profit (₹)</th>
                                        <th className="py-3 px-4 text-right">Profit Margin</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {productPerformance.map((p, idx) => (
                                        <tr key={idx} className="hover:bg-gray-50 transition-colors">
                                            <td className="py-3 px-4 text-xs font-mono text-gray-400">{idx + 1}</td>
                                            <td className="py-3 px-4">
                                                <span className="font-semibold text-gray-900 block">{p.product_name}</span>
                                                {p.size && <span className="text-xs font-medium text-gray-700 block mt-0.5">Size: {p.size}</span>}
                                                {(p.product_description || p.description) && (
                                                    <span className="text-xs text-gray-500 italic block mt-0.5 max-w-xs whitespace-normal break-words">
                                                        {p.product_description || p.description}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 px-4 text-center font-mono text-xs text-gray-700">
                                                <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                                    {isLoose(p.unit) ? `Loose (${p.unit})` : `${p.packet_size} pcs`}
                                                </span>
                                            </td>
                                            <td className="py-3 px-4 text-right font-mono text-gray-800">
                                                <div>{formatQty(p.packets_sold, p.unit)}</div>
                                                {!isLoose(p.unit) && p.packet_size > 1 && (
                                                    <div className="text-[11px] text-gray-400 font-normal">
                                                        ({p.total_pieces || (p.packets_sold * p.packet_size)} pcs)
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 px-4 text-right font-mono font-semibold text-emerald-700">₹{p.revenue.toLocaleString()}</td>
                                            <td className="py-3 px-4 text-right font-mono text-gray-600">₹{p.cost.toLocaleString()}</td>
                                            <td className="py-3 px-4 text-right font-mono font-bold text-indigo-600">₹{p.profit.toLocaleString()}</td>
                                            <td className="py-3 px-4 text-right font-mono">
                                                <span className={`px-2 py-0.5 rounded text-xs font-semibold ${p.margin >= 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>
                                                    {p.margin}%
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="bg-gray-50 font-bold border-t-2 border-gray-200 text-xs text-gray-700">
                                    <tr>
                                        <td colSpan="2" className="py-3.5 px-4 text-right uppercase tracking-wider">Total:</td>
                                        <td className="py-3.5 px-4 text-center font-mono text-gray-400">-</td>
                                        <td className="py-3.5 px-4 text-right font-mono text-gray-900">
                                            {productPerformance.filter((p) => !isLoose(p.unit)).reduce((sum, p) => sum + (p.packets_sold || 0), 0)} pkts
                                            {Object.entries(productPerformance.filter((p) => isLoose(p.unit)).reduce((acc, p) => ({ ...acc, [p.unit]: (acc[p.unit] || 0) + p.packets_sold }), {}))
                                                .map(([unit, qty]) => <span key={unit} className="block text-xs">+ {formatQty(qty, unit)}</span>)}
                                        </td>
                                        <td className="py-3.5 px-4 text-right font-mono text-emerald-700">₹{summary.totalRevenue.toLocaleString()}</td>
                                        <td className="py-3.5 px-4 text-right font-mono text-gray-600">₹{summary.totalCogs.toLocaleString()}</td>
                                        <td className="py-3.5 px-4 text-right font-mono text-indigo-700">₹{summary.grossProfit.toLocaleString()}</td>
                                        <td className="py-3.5 px-4 text-right font-mono">{summary.grossMargin}%</td>
                                    </tr>
                                </tfoot>
                            </table>
                        )}
                    </div>
                </div>

                {/* Overhead Costs Log */}
                {overheadCosts.length > 0 && (
                    <div className="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                        <div className="p-5 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                            <h2 className="text-base font-bold text-gray-900 flex items-center uppercase tracking-wider">
                                <FaReceipt className="mr-2 text-red-500" /> Overhead Costs Breakdown
                            </h2>
                            <span className="text-xs font-mono text-red-600 font-bold">Total: ₹{summary.totalOverhead.toLocaleString()}</span>
                        </div>

                        <div className="p-5 overflow-x-auto">
                            <table className="w-full text-left text-sm min-w-max border rounded-lg overflow-hidden">
                                <thead>
                                    <tr className="bg-gray-100 text-xs font-medium text-gray-900 uppercase">
                                        <th className="py-3 px-4">Date</th>
                                        <th className="py-3 px-4">Description</th>
                                        <th className="py-3 px-4 text-right">Amount (₹)</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100">
                                    {overheadCosts.map((cost) => (
                                        <tr key={cost.id} className="hover:bg-gray-50 transition-colors">
                                            <td className="py-3 px-4 font-mono text-xs text-gray-600">{cost.cost_date}</td>
                                            <td className="py-3 px-4 font-medium text-gray-900">{cost.description}</td>
                                            <td className="py-3 px-4 text-right font-mono font-bold text-red-600">₹{cost.amount}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
