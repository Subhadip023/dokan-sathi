import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import React, { useState, useMemo, useCallback } from 'react';
import { toast } from 'react-hot-toast';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import SearchableSelect from '@/Components/SearchableSelect';
import { groupFamiliesTogether } from '@/lib/sortSizes';
import debounce from 'lodash/debounce';
import {
    FaRecycle,
    FaExclamationTriangle,
    FaStore,
    FaCalendarAlt,
    FaRupeeSign,
    FaBoxes,
    FaPlus,
    FaSearch,
    FaTrash,
    FaInfoCircle,
    FaCheckCircle,
    FaReceipt,
    FaArrowDown,
    FaArrowUp
} from 'react-icons/fa';
import { MdDeleteOutline } from 'react-icons/md';
import { isLoose, qtyMin, qtyStep, parseQty, formatQty, perUnit } from '@/lib/units';

export default function StockAdjustmentIndex({ adjustments, products = [], summary, filters }) {
    const current_dokan = usePage().props.auth.current_dokan;
    const user = usePage().props.auth.user;
    const isOwner = (user?.role ?? 1) === 1;

    const [showModal, setShowModal] = useState(false);
    const [search, setSearch] = useState(filters.search || '');
    const [typeFilter, setTypeFilter] = useState(filters.type || 'all');
    const [periodFilter, setPeriodFilter] = useState(filters.period || 'all');

    const getTodayDate = () => new Date().toISOString().split('T')[0];

    const { data, setData, post, processing, errors, reset } = useForm({
        product_id: '',
        type: 'damage',
        quantity: 1,
        adjustment_date: getTodayDate(),
        note: '',
        create_overhead_expense: true,
    });

    const selectedProduct = useMemo(() => {
        if (!data.product_id) return null;
        return products.find(p => String(p.id) === String(data.product_id)) || null;
    }, [data.product_id, products]);

    // SearchableSelect keys options by `id` and shows name, price and stock for products.
    // Sizes of a product family are listed together under one heading.
    const productOptions = useMemo(() => groupFamiliesTogether(products), [products]);

    const estimatedTotalCost = useMemo(() => {
        if (!selectedProduct) return 0;
        const qty = parseFloat(data.quantity) || 0;
        const rate = parseFloat(selectedProduct.cost_rate) || 0;
        return Math.round(qty * rate * 100) / 100;
    }, [selectedProduct, data.quantity]);

    const performFilter = useCallback(
        debounce((query, type, period) => {
            router.get(
                route('stock-adjustments.index'),
                { search: query, type: type === 'all' ? undefined : type, period: period === 'all' ? undefined : period },
                { preserveState: true, replace: true }
            );
        }, 400),
        []
    );

    const handleSearchChange = (e) => {
        const val = e.target.value;
        setSearch(val);
        performFilter(val, typeFilter, periodFilter);
    };

    const handleTypeFilterChange = (newType) => {
        setTypeFilter(newType);
        router.get(
            route('stock-adjustments.index'),
            { search: search, type: newType === 'all' ? undefined : newType, period: periodFilter === 'all' ? undefined : periodFilter },
            { preserveState: true, replace: true }
        );
    };

    const handlePeriodChange = (newPeriod) => {
        setPeriodFilter(newPeriod);
        router.get(
            route('stock-adjustments.index'),
            { search: search, type: typeFilter === 'all' ? undefined : typeFilter, period: newPeriod === 'all' ? undefined : newPeriod },
            { preserveState: true, replace: true }
        );
    };

    const openAddModal = (presetProductId = '') => {
        reset();
        setData({
            product_id: presetProductId || (products.length > 0 ? products[0].id : ''),
            type: 'damage',
            quantity: 1,
            adjustment_date: getTodayDate(),
            note: '',
            create_overhead_expense: true,
        });
        setShowModal(true);
    };

    const handleSave = (e) => {
        e.preventDefault();
        post(route('stock-adjustments.store'), {
            onSuccess: () => {
                toast.success('Stock adjustment note logged successfully');
                setShowModal(false);
                reset();
            },
            onError: (err) => {
                toast.error('Failed to log stock adjustment. Please check errors.');
            }
        });
    };

    const handleDelete = (item) => {
        if (!confirm(`Are you sure you want to revert this ${item.type} adjustment for "${item.product?.name}"? Stock count will be restored.`)) {
            return;
        }

        router.delete(route('stock-adjustments.destroy', item.id), {
            onSuccess: () => toast.success('Adjustment reverted and stock restored'),
            onError: () => toast.error('Failed to revert adjustment'),
        });
    };

    const getTypeBadge = (type) => {
        switch (type) {
            case 'damage':
                return {
                    label: 'Damaged / Broken',
                    bg: 'bg-red-50 text-red-700 border-red-200',
                    dot: 'bg-red-500',
                    icon: FaExclamationTriangle,
                };
            case 'expired':
                return {
                    label: 'Expired Goods',
                    bg: 'bg-amber-50 text-amber-800 border-amber-200',
                    dot: 'bg-amber-500',
                    icon: FaCalendarAlt,
                };
            case 'shop_use':
                return {
                    label: 'Used in Shop / Consumed',
                    bg: 'bg-blue-50 text-blue-700 border-blue-200',
                    dot: 'bg-blue-500',
                    icon: FaStore,
                };
            case 'lost':
                return {
                    label: 'Lost / Missing',
                    bg: 'bg-gray-100 text-gray-700 border-gray-300',
                    dot: 'bg-gray-500',
                    icon: FaArrowDown,
                };
            case 'return_restock':
                return {
                    label: 'Restocked / Reused',
                    bg: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    dot: 'bg-emerald-500',
                    icon: FaArrowUp,
                };
            default:
                return {
                    label: type,
                    bg: 'bg-gray-50 text-gray-700 border-gray-200',
                    dot: 'bg-gray-400',
                    icon: FaRecycle,
                };
        }
    };

    return (
        <AuthenticatedLayout header="Damaged & Shop Use Log">
            <Head title="Damaged & Shop Use Log" />

            <div className="py-6">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                    {/* Header bar */}
                    <div className="bg-white p-5 rounded-2xl shadow-sm border border-gray-200 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5">
                                <div className="p-2.5 bg-rose-50 text-rose-600 rounded-xl">
                                    <FaRecycle size={22} />
                                </div>
                                <div>
                                    <h1 className="text-xl font-bold text-gray-900">Damaged & Shop Use Log</h1>
                                    <p className="text-xs text-gray-500">
                                        Track broken goods, expired stock, store consumption (cleaning, pantry), and returned items.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center gap-3 w-full md:w-auto">
                            <PrimaryButton
                                onClick={() => openAddModal()}
                                className="flex items-center justify-center gap-2 w-full md:w-auto shadow-sm"
                            >
                                <FaPlus size={13} /> Record Note / Adjustment
                            </PrimaryButton>
                        </div>
                    </div>

                    {/* Stat Cards */}
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div className="bg-white p-4 rounded-xl shadow-sm border border-red-100 bg-gradient-to-br from-white to-red-50/40">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider">Damage / Expiry Loss</span>
                                <span className="p-2 bg-red-100 text-red-600 rounded-lg"><FaExclamationTriangle size={14} /></span>
                            </div>
                            <div className="mt-2 text-2xl font-black text-red-600">
                                {isOwner ? (summary.totalDamageLoss !== null ? `₹${summary.totalDamageLoss.toLocaleString()}` : '-') : 'Protected'}
                            </div>
                            <span className="text-xs text-gray-400 mt-1 block">Wasted inventory cost</span>
                        </div>

                        <div className="bg-white p-4 rounded-xl shadow-sm border border-blue-100 bg-gradient-to-br from-white to-blue-50/40">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider">Shop Consumption</span>
                                <span className="p-2 bg-blue-100 text-blue-600 rounded-lg"><FaStore size={14} /></span>
                            </div>
                            <div className="mt-2 text-2xl font-black text-blue-600">
                                {isOwner ? (summary.totalShopUseCost !== null ? `₹${summary.totalShopUseCost.toLocaleString()}` : '-') : 'Protected'}
                            </div>
                            <span className="text-xs text-gray-400 mt-1 block">Used in shop / overhead</span>
                        </div>

                        <div className="bg-white p-4 rounded-xl shadow-sm border border-gray-200">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Deducted</span>
                                <span className="p-2 bg-gray-100 text-gray-600 rounded-lg"><FaBoxes size={14} /></span>
                            </div>
                            <div className="mt-2 text-2xl font-black text-gray-900">
                                {summary.totalAdjustedPackets} <span className="text-sm font-medium text-gray-500">pkts</span>
                                <span className="block text-[10px] font-normal text-gray-400">packet items only</span>
                            </div>
                            <span className="text-xs text-gray-400 mt-1 block">Damaged + Used + Expired</span>
                        </div>

                        <div className="bg-white p-4 rounded-xl shadow-sm border border-emerald-100 bg-gradient-to-br from-white to-emerald-50/40">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-gray-500 uppercase tracking-wider">Restocked / Reused</span>
                                <span className="p-2 bg-emerald-100 text-emerald-600 rounded-lg"><FaArrowUp size={14} /></span>
                            </div>
                            <div className="mt-2 text-2xl font-black text-emerald-600">
                                {summary.totalRestockedPackets} <span className="text-sm font-medium text-gray-500">pkts</span>
                                <span className="block text-[10px] font-normal text-gray-400">packet items only</span>
                            </div>
                            <span className="text-xs text-gray-400 mt-1 block">Added back to shelf</span>
                        </div>
                    </div>

                    {/* Filter Bar */}
                    <div className="bg-white p-4 rounded-xl shadow-sm border border-gray-200 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                        {/* Search */}
                        <div className="relative flex-1">
                            <FaSearch className="absolute left-3.5 top-3.5 text-gray-400" size={14} />
                            <input
                                type="text"
                                placeholder="Search by product name or reason note..."
                                value={search}
                                onChange={handleSearchChange}
                                className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>

                        {/* Period Filter */}
                        <div className="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0">
                            {[
                                { key: 'all', label: 'All Time' },
                                { key: 'today', label: 'Today' },
                                { key: 'this_week', label: 'This Week' },
                                { key: 'this_month', label: 'This Month' },
                            ].map((p) => (
                                <button
                                    key={p.key}
                                    type="button"
                                    onClick={() => handlePeriodChange(p.key)}
                                    className={`px-3 py-1.5 text-xs font-medium rounded-lg transition-colors whitespace-nowrap ${
                                        periodFilter === p.key
                                            ? 'bg-indigo-600 text-white shadow-xs'
                                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                                    }`}
                                >
                                    {p.label}
                                </button>
                            ))}
                        </div>

                        {/* Type Dropdown */}
                        <div className="shrink-0">
                            <select
                                value={typeFilter}
                                onChange={(e) => handleTypeFilterChange(e.target.value)}
                                className="w-full md:w-auto text-xs py-2 px-3 border border-gray-300 rounded-lg font-medium text-gray-700 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="all">All Note Types</option>
                                <option value="damage">🔴 Damaged / Broken</option>
                                <option value="expired">🟡 Expired</option>
                                <option value="shop_use">🔵 Shop / Internal Use</option>
                                <option value="lost">⚫ Lost / Missing</option>
                                <option value="return_restock">🟢 Restocked / Reused</option>
                            </select>
                        </div>
                    </div>

                    {/* Adjustments Table / Cards */}
                    <div className="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden">
                        {adjustments.data.length === 0 ? (
                            <div className="py-16 text-center text-gray-500">
                                <FaRecycle className="mx-auto text-gray-300 mb-3" size={42} />
                                <h3 className="text-base font-bold text-gray-800">No Adjustment Records Found</h3>
                                <p className="text-xs text-gray-400 mt-1 max-w-sm mx-auto">
                                    When items are broken, expired, or used inside the store, click "Record Note / Adjustment" to keep track.
                                </p>
                                <div className="mt-5">
                                    <PrimaryButton onClick={() => openAddModal()} className="text-xs">
                                        <FaPlus size={12} className="mr-1.5" /> Record First Note
                                    </PrimaryButton>
                                </div>
                            </div>
                        ) : (
                            <>
                                {/* Mobile View (Cards) */}
                                <div className="block md:hidden divide-y divide-gray-100">
                                    {adjustments.data.map((item) => {
                                        const badge = getTypeBadge(item.type);
                                        const BadgeIcon = badge.icon;
                                        return (
                                            <div key={item.id} className="p-4 space-y-3">
                                                <div className="flex justify-between items-start gap-2">
                                                    <div>
                                                        <span className="text-xs text-gray-400 font-mono block">
                                                            {new Date(item.adjustment_date).toLocaleDateString()}
                                                        </span>
                                                        <h4 className="font-bold text-gray-900 text-base">{item.product?.name}</h4>
                                                    </div>
                                                    <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border ${badge.bg}`}>
                                                        <BadgeIcon size={11} /> {badge.label}
                                                    </span>
                                                </div>

                                                <div className="flex justify-between items-center bg-gray-50 p-2.5 rounded-lg text-xs">
                                                    <div>
                                                        <span className="text-gray-500 block">Quantity</span>
                                                        <span className="font-bold text-gray-900 text-sm">
                                                            {formatQty(item.quantity, item.unit)}{' '}
                                                            {!isLoose(item.unit) && (
                                                                <span className="text-gray-400 font-normal">
                                                                    ({item.quantity * (item.packet_size || 1)} pcs)
                                                                </span>
                                                            )}
                                                        </span>
                                                    </div>
                                                    {isOwner && item.total_cost !== undefined && (
                                                        <div className="text-right">
                                                            <span className="text-gray-500 block">Cost Value</span>
                                                            <span className="font-bold text-rose-600 text-sm">
                                                                ₹{item.total_cost}
                                                            </span>
                                                        </div>
                                                    )}
                                                </div>

                                                {item.note && (
                                                    <div className="text-xs text-gray-600 bg-amber-50/60 border border-amber-200/50 p-2.5 rounded-lg italic">
                                                        "{item.note}"
                                                    </div>
                                                )}

                                                {item.overhead_cost_id && (
                                                    <div className="inline-flex items-center gap-1 text-[11px] font-medium text-blue-600 bg-blue-50 px-2 py-0.5 rounded">
                                                        <FaReceipt size={10} /> Converted to Shop Expense
                                                    </div>
                                                )}

                                                <div className="flex justify-between items-center pt-2 text-xs text-gray-400 border-t border-gray-100">
                                                    <span>By: {item.user?.name || 'Staff'}</span>
                                                    <button
                                                        onClick={() => handleDelete(item)}
                                                        className="text-red-600 hover:text-red-800 font-medium flex items-center gap-1 py-1"
                                                    >
                                                        <MdDeleteOutline size={16} /> Revert
                                                    </button>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                {/* Desktop View (Table) */}
                                <div className="hidden md:block overflow-x-auto">
                                    <table className="w-full text-left text-sm text-gray-600">
                                        <thead className="bg-gray-50 border-b border-gray-200 text-xs font-bold uppercase text-gray-600 tracking-wider">
                                            <tr>
                                                <th className="px-5 py-3.5">Date</th>
                                                <th className="px-5 py-3.5">Product</th>
                                                <th className="px-5 py-3.5">Type & Reason</th>
                                                <th className="px-5 py-3.5 text-center">Adjusted Qty</th>
                                                {isOwner && <th className="px-5 py-3.5 text-right">Cost Value</th>}
                                                <th className="px-5 py-3.5">Note / Details</th>
                                                <th className="px-5 py-3.5 text-center">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {adjustments.data.map((item) => {
                                                const badge = getTypeBadge(item.type);
                                                const BadgeIcon = badge.icon;
                                                return (
                                                    <tr key={item.id} className="hover:bg-gray-50/80 transition-colors">
                                                        <td className="px-5 py-4 whitespace-nowrap font-mono text-xs text-gray-500">
                                                            {new Date(item.adjustment_date).toLocaleDateString('en-IN', {
                                                                day: '2-digit',
                                                                month: 'short',
                                                                year: 'numeric'
                                                            })}
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            <span className="font-bold text-gray-900 block">{item.product?.name}</span>
                                                            <span className="text-xs text-gray-400">
                                                                Pack size: {item.packet_size} pcs
                                                            </span>
                                                        </td>
                                                        <td className="px-5 py-4">
                                                            <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border ${badge.bg}`}>
                                                                <BadgeIcon size={12} /> {badge.label}
                                                            </span>
                                                            {item.overhead_cost_id && (
                                                                <span className="ml-2 inline-flex items-center gap-1 text-[11px] font-medium text-blue-600 bg-blue-50 border border-blue-200 px-2 py-0.5 rounded-full">
                                                                    <FaReceipt size={10} /> In Overhead Costs
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-5 py-4 text-center">
                                                            <span className={`font-mono font-bold text-sm ${item.type === 'return_restock' ? 'text-emerald-600' : 'text-gray-900'}`}>
                                                                {item.type === 'return_restock' ? '+' : '-'}{formatQty(item.quantity, item.unit)}
                                                            </span>
                                                            {!isLoose(item.unit) && (
                                                                <span className="text-xs text-gray-400 block">
                                                                    ({item.quantity * (item.packet_size || 1)} pcs)
                                                                </span>
                                                            )}
                                                        </td>
                                                        {isOwner && (
                                                            <td className="px-5 py-4 text-right whitespace-nowrap font-mono font-bold text-sm">
                                                                {item.total_cost !== undefined ? (
                                                                    <span className={item.type === 'return_restock' ? 'text-emerald-700' : 'text-rose-600'}>
                                                                        ₹{item.total_cost.toLocaleString()}
                                                                    </span>
                                                                ) : '-'}
                                                                {item.cost_rate !== undefined && (
                                                                    <span className="text-xs text-gray-400 block font-normal">
                                                                        @ ₹{item.cost_rate}{perUnit(item.unit)}
                                                                    </span>
                                                                )}
                                                            </td>
                                                        )}
                                                        <td className="px-5 py-4 max-w-xs">
                                                            {item.note ? (
                                                                <span className="text-xs text-gray-700 bg-amber-50/70 border border-amber-200/60 rounded px-2 py-1 block">
                                                                    {item.note}
                                                                </span>
                                                            ) : (
                                                                <span className="text-xs text-gray-300 italic">No notes added</span>
                                                            )}
                                                            <span className="text-[11px] text-gray-400 block mt-1">
                                                                Logged by {item.user?.name || 'Staff'}
                                                            </span>
                                                        </td>
                                                        <td className="px-5 py-4 text-center">
                                                            <button
                                                                onClick={() => handleDelete(item)}
                                                                title="Revert adjustment & restore stock"
                                                                className="text-red-500 hover:text-red-700 hover:scale-110 p-1.5 transition-all"
                                                            >
                                                                <MdDeleteOutline size={19} />
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}

                        {/* Pagination */}
                        {adjustments.links && adjustments.links.length > 3 && (
                            <div className="p-4 border-t border-gray-200 flex justify-center">
                                <Pagination links={adjustments.links} />
                            </div>
                        )}
                    </div>

                </div>
            </div>

            {/* Modal to Record Note / Adjustment */}
            <Modal show={showModal} onClose={() => setShowModal(false)} maxWidth="2xl">
                <div className="p-6">
                    <div className="flex items-center justify-between pb-3 border-b border-gray-100">
                        <div className="flex items-center gap-2 text-gray-900">
                            <div className="p-2 bg-rose-50 text-rose-600 rounded-lg">
                                <FaRecycle size={18} />
                            </div>
                            <h2 className="text-lg font-bold">Record Damaged / Reused / Shop Note</h2>
                        </div>
                        <button
                            onClick={() => setShowModal(false)}
                            className="text-gray-400 hover:text-gray-600 text-xl font-bold"
                        >
                            &times;
                        </button>
                    </div>

                    <form onSubmit={handleSave} className="mt-5 space-y-4">
                        {/* Select Product */}
                        <div>
                            <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                                Select Product <span className="text-red-500">*</span>
                            </label>
                            <SearchableSelect
                                options={productOptions}
                                value={data.product_id}
                                onChange={(val) => setData('product_id', val)}
                                placeholder="Search & choose product..."
                                searchPlaceholder="Type product name..."
                                error={!!errors.product_id}
                            />
                            {errors.product_id && (
                                <p className="text-xs text-red-600 mt-1">{errors.product_id}</p>
                            )}

                            {selectedProduct && (
                                <div className="mt-2 p-2.5 bg-gray-50 border border-gray-200 rounded-lg flex items-center justify-between text-xs text-gray-600">
                                    <span>
                                        Current Stock: <strong className="text-gray-900">{formatQty(selectedProduct.purchased_packets, selectedProduct.unit)}</strong>{' '}
                                        {!isLoose(selectedProduct.unit) && `(${selectedProduct.purchased_packets * (selectedProduct.packet_size || 1)} pcs)`}
                                    </span>
                                    {isOwner && (
                                        <span>
                                            Cost Rate: <strong className="text-indigo-700">₹{selectedProduct.cost_rate}</strong>{perUnit(selectedProduct.unit)}
                                        </span>
                                    )}
                                </div>
                            )}
                        </div>

                        {/* Adjustment Category / Type */}
                        <div>
                            <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">
                                Note / Reason Category <span className="text-red-500">*</span>
                            </label>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                {[
                                    {
                                        key: 'damage',
                                        title: 'Damaged / Broken',
                                        subtitle: 'নষ্ট বা ভেঙে যাওয়া',
                                        color: 'border-red-500 bg-red-50/50 text-red-700',
                                        icon: FaExclamationTriangle
                                    },
                                    {
                                        key: 'expired',
                                        title: 'Expired Goods',
                                        subtitle: 'মেয়াদোত্তীর্ণ মাল',
                                        color: 'border-amber-500 bg-amber-50/50 text-amber-700',
                                        icon: FaCalendarAlt
                                    },
                                    {
                                        key: 'shop_use',
                                        title: 'Used in Shop (Reused)',
                                        subtitle: 'দোকানের কাজে ব্যবহার',
                                        color: 'border-blue-500 bg-blue-50/50 text-blue-700',
                                        icon: FaStore
                                    },
                                    {
                                        key: 'lost',
                                        title: 'Lost / Missing',
                                        subtitle: 'চুরি বা হারিয়ে গেছে',
                                        color: 'border-gray-500 bg-gray-50 text-gray-700',
                                        icon: FaArrowDown
                                    },
                                    {
                                        key: 'return_restock',
                                        title: 'Returned & Reusable',
                                        subtitle: 'ফেরত ও পুনঃব্যবহার',
                                        color: 'border-emerald-500 bg-emerald-50/50 text-emerald-700',
                                        icon: FaArrowUp
                                    },
                                ].map((cat) => {
                                    const isSelected = data.type === cat.key;
                                    const Icon = cat.icon;
                                    return (
                                        <button
                                            key={cat.key}
                                            type="button"
                                            onClick={() => setData('type', cat.key)}
                                            className={`p-3 rounded-xl border text-left flex items-start gap-2.5 transition-all ${
                                                isSelected
                                                    ? `${cat.color} border-2 shadow-xs font-bold ring-2 ring-indigo-500/20`
                                                    : 'border-gray-200 bg-white text-gray-600 hover:border-gray-300'
                                            }`}
                                        >
                                            <Icon className="shrink-0 mt-0.5" size={15} />
                                            <div>
                                                <div className="text-xs font-bold">{cat.title}</div>
                                                <div className="text-[11px] text-gray-500 mt-0.5">{cat.subtitle}</div>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Quantity & Date */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                    Quantity ({isLoose(selectedProduct?.unit) ? selectedProduct.unit : 'Packets'}) <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="number"
                                    min={qtyMin(selectedProduct?.unit)}
                                    step={qtyStep(selectedProduct?.unit)}
                                    value={data.quantity}
                                    onChange={(e) => setData('quantity', e.target.value)}
                                    className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                                    required
                                />
                                {selectedProduct && !isLoose(selectedProduct.unit) && (
                                    <span className="text-[11px] text-gray-500 mt-1 block">
                                        = {(parseQty(data.quantity, selectedProduct.unit) * (selectedProduct.packet_size || 1))} pieces
                                    </span>
                                )}
                                {errors.quantity && (
                                    <p className="text-xs text-red-600 mt-1">{errors.quantity}</p>
                                )}
                            </div>

                            <div>
                                <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                    Date <span className="text-red-500">*</span>
                                </label>
                                <input
                                    type="date"
                                    value={data.adjustment_date}
                                    onChange={(e) => setData('adjustment_date', e.target.value)}
                                    className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                                    required
                                />
                                {errors.adjustment_date && (
                                    <p className="text-xs text-red-600 mt-1">{errors.adjustment_date}</p>
                                )}
                            </div>
                        </div>

                        {/* Shop Use Overhead Expense toggle */}
                        {data.type === 'shop_use' && (
                            <div className="bg-blue-50 border border-blue-200 rounded-xl p-3 flex items-start gap-3">
                                <input
                                    type="checkbox"
                                    id="create_overhead_expense"
                                    checked={data.create_overhead_expense}
                                    onChange={(e) => setData('create_overhead_expense', e.target.checked)}
                                    className="mt-1 h-4 w-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500"
                                />
                                <label htmlFor="create_overhead_expense" className="text-xs text-blue-900 cursor-pointer">
                                    <span className="font-bold block">Record value as Dokan Overhead Expense (দোকানের খরচ)</span>
                                    Automatically adds ₹{estimatedTotalCost} to your Dokan Overhead Costs for accurate P&L calculation.
                                </label>
                            </div>
                        )}

                        {/* Note / Remarks */}
                        <div>
                            <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                Detailed Note / Reason
                            </label>
                            <textarea
                                rows="2"
                                value={data.note}
                                onChange={(e) => setData('note', e.target.value)}
                                placeholder="e.g., Leaked during unpacking; Floor cleaner used for counter; Customer returned unsealed..."
                                className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                            ></textarea>
                            {errors.note && (
                                <p className="text-xs text-red-600 mt-1">{errors.note}</p>
                            )}
                        </div>

                        {/* Impact Preview Card */}
                        {selectedProduct && isOwner && (
                            <div className="p-3 bg-amber-50/70 border border-amber-200 rounded-xl flex items-center justify-between text-xs text-amber-900">
                                <div>
                                    <span className="font-semibold block">Inventory & Financial Impact:</span>
                                    <span>
                                        {data.type === 'return_restock' ? 'Restocking ' : 'Deducting '} 
                                        <strong>{formatQty(data.quantity, selectedProduct?.unit)}</strong> from available stock.
                                    </span>
                                </div>
                                <div className="text-right">
                                    <span className="text-[11px] text-amber-700 block">Total Value</span>
                                    <span className="text-base font-black text-amber-900">₹{estimatedTotalCost}</span>
                                </div>
                            </div>
                        )}

                        {/* Modal Footer */}
                        <div className="flex justify-end items-center gap-3 pt-3 border-t border-gray-100">
                            <SecondaryButton type="button" onClick={() => setShowModal(false)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={processing || !data.product_id}>
                                {processing ? 'Saving...' : 'Save Note & Adjust Stock'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
