import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState, useRef, useEffect, useLayoutEffect } from 'react';
import { toast } from 'react-hot-toast';
import PaidByPicker from '@/Components/PaidByPicker';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import SearchableSelect from '@/Components/SearchableSelect';
import sortSizes, { groupFamiliesTogether } from '@/lib/sortSizes';
import { FaShoppingCart, FaArrowLeft, FaPlus, FaTrash, FaUser, FaCalendarAlt, FaRupeeSign, FaBoxes, FaReceipt, FaTag, FaKeyboard, FaTimes } from 'react-icons/fa';
import { isLoose, qtyMin, qtyStep, parseQty, cleanQty, formatQty, perUnit } from '@/lib/units';
import { getEffectiveRate, getFixedPrice, getListRate, DISCOUNT_TYPE_COST_PLUS, DISCOUNT_TYPE_PERCENTAGE } from '@/lib/pricing';


export default function CreateSale({ products, customers, staff = [] }) {
    const current_dokan = usePage().props.auth.current_dokan;

    const getTodayDate = () => new Date().toISOString().split('T')[0];

    const createInitialItem = (productId = '', rate = '', targetCustomer = null) => {
        let initialRate = rate;
        if (productId && (initialRate === '' || initialRate === null || initialRate === undefined)) {
            const prod = products.find(p => String(p.id) === String(productId));
            if (prod) initialRate = getEffectiveRate(prod, targetCustomer || selectedCustomer);
        }
        return {
            product_id: productId || '',
            qty: 1,
            rate: initialRate !== '' && initialRate !== null && initialRate !== undefined ? initialRate : '',
            discount: 0,
        };
    };

    const { data, setData, post, errors, processing } = useForm({
        dokan_id: current_dokan?.id,
        sale_date: getTodayDate(),
        customer_id: '',
        // Staff credited with this sale (commission). '' = the owner.
        sold_by: '',
        order_discount: 0,
        payment_status: 'full_paid',
        paid_amount: '',
        paid_by: 'cash',
        items: [],
    });

    // Refs for keyboard shortcuts (strictly max 2 keys)
    const quickProductSelectRef = useRef(null);

    // Show item rows as a table only when the list has room for it, else as cards. Measured on
    // the list itself: beside the sidebar and summary it is narrow even on a laptop, and a
    // squeezed table hides the quantity. Only one layout is mounted, so hidden duplicate
    // (required) inputs can't block form submission.
    const TABLE_MIN_WIDTH = 800;
    const itemsRef = useRef(null);
    const [useCards, setUseCards] = useState(true);
    useLayoutEffect(() => {
        const measure = () => setUseCards(itemsRef.current.clientWidth < TABLE_MIN_WIDTH);
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(itemsRef.current);
        return () => observer.disconnect();
    }, []);

    // The customer pages open in a new tab. On return, refresh the customer list only;
    // the bill being typed is kept.
    const customerTabOpened = useRef(false);
    useEffect(() => {
        const onFocus = () => {
            if (!customerTabOpened.current) return;
            customerTabOpened.current = false;
            router.reload({ only: ['customers'] });
        };
        window.addEventListener('focus', onFocus);
        return () => window.removeEventListener('focus', onFocus);
    }, []);
    const customerSelectRef = useRef(null);
    const orderDiscountRef = useRef(null);
    const paidAmountRef = useRef(null);
    const [showShortcutsModal, setShowShortcutsModal] = useState(false);

    // Quick add product from search/dropdown selector
    const [quickSelectedProductId, setQuickSelectedProductId] = useState('');

    const selectedCustomer = useMemo(() => {
        if (!data.customer_id) return null;
        return customers.find(c => String(c.id) === String(data.customer_id)) || null;
    }, [customers, data.customer_id]);

    const handleCustomerChange = (customerId) => {
        const newCust = customers.find(c => String(c.id) === String(customerId)) || null;
        if (data.items.length > 0) {
            const updatedItems = data.items.map(item => {
                if (!item.product_id) return item;
                const prod = products.find(p => String(p.id) === String(item.product_id));
                if (!prod) return item;
                return {
                    ...item,
                    rate: getEffectiveRate(prod, newCust)
                };
            });
            setData(prev => ({
                ...prev,
                customer_id: customerId,
                items: updatedItems,
            }));
            if (newCust?.group) {
                const group = newCust.group;
                const ruleDesc = parseInt(group.discount_type) === DISCOUNT_TYPE_COST_PLUS
                    ? 'group rate' // never show cost: the customer may be watching this screen
                    : (parseInt(group.discount_type) === DISCOUNT_TYPE_PERCENTAGE
                        ? `${parseFloat(group.discount_value)}% discount`
                        : `₹${parseFloat(group.discount_value).toFixed(2)} discount`);
                toast.success(`Applied "${group.name}" pricing (${ruleDesc})`, { icon: '🏷️' });
            } else if (selectedCustomer?.group) {
                toast('Reset to standard price list rates');
            }
        } else {
            setData('customer_id', customerId);
            if (newCust?.group) {
                toast(`Customer tier: ${newCust.group.name}`, { icon: '🏷️' });
            }
        }
    };

    const handleAddQuickProduct = (productIdOverride = null) => {
        const prodId = productIdOverride || quickSelectedProductId;
        if (!prodId) return;

        // Check if already in cart, if so increase qty
        const existingIdx = data.items.findIndex(item => String(item.product_id) === String(prodId));
        if (existingIdx >= 0) {
            const newItems = [...data.items];
            const existingProduct = products.find(p => String(p.id) === String(prodId));
            newItems[existingIdx].qty = cleanQty(parseQty(newItems[existingIdx].qty, existingProduct?.unit) + 1);
            setData('items', newItems);
            toast.success('Product quantity increased');
        } else {
            setData('items', [...data.items, createInitialItem(prodId, '', selectedCustomer)]);
            toast.success('Product added to invoice');
        }
        setQuickSelectedProductId('');
    };

    const addItemRow = () => {
        setData('items', [...data.items, createInitialItem('', '', selectedCustomer)]);
    };

    const removeItemRow = (index) => {
        const newItems = data.items.filter((_, i) => i !== index);
        setData('items', newItems);
        toast.success('Product removed from invoice');
    };

    const updateItemRow = (index, field, value) => {
        const newItems = [...data.items];
        newItems[index][field] = value;
        if (field === 'product_id') {
            const prod = products.find(p => String(p.id) === String(value));
            if (prod) {
                newItems[index]['rate'] = getEffectiveRate(prod, selectedCustomer);
            }
        }
        setData('items', newItems);
    };

    // Calculate Grand Totals & Order Level Discount Split
    const grandTotals = useMemo(() => {
        let subtotal = 0;
        let itemDiscountsSum = 0;
        let totalPackets = 0;
        let totalPieces = 0;
        const looseTotals = {}; // e.g. { kg: 7.5 } — can't be added to packets

        const numItems = data.items.length;
        const overallOrderDiscount = parseFloat(data.order_discount) || 0;
        const splitDiscountPerItem = numItems > 0 ? overallOrderDiscount / numItems : 0;

        data.items.forEach(item => {
            const product = products.find(p => String(p.id) === String(item.product_id));
            const qty = parseQty(item.qty, product?.unit);
            const discount = parseFloat(item.discount) || 0;
            const rate = (item.rate !== undefined && item.rate !== '' && !isNaN(parseFloat(item.rate)))
                ? parseFloat(item.rate)
                : (product ? getListRate(product, selectedCustomer) : 0);

            if (product) {
                const lineTotal = qty * rate;
                subtotal += lineTotal;
                itemDiscountsSum += discount;
                if (isLoose(product.unit)) {
                    looseTotals[product.unit] = cleanQty((looseTotals[product.unit] || 0) + qty);
                } else {
                    totalPackets += qty;
                    totalPieces += qty * product.packet_size;
                }
            }
        });

        const totalDiscount = itemDiscountsSum + overallOrderDiscount;
        const grandTotal = Math.max(0, subtotal - totalDiscount);

        return {
            subtotal,
            itemDiscountsSum,
            overallOrderDiscount,
            totalDiscount,
            splitDiscountPerItem,
            grandTotal,
            totalPackets,
            totalPieces,
            looseTotals
        };
    }, [data.items, data.order_discount, products, selectedCustomer]);

    const paymentBreakdown = useMemo(() => {
        const grandTotal = grandTotals.grandTotal;
        let paid = 0;
        let due = 0;

        if (data.payment_status === 'full_paid') {
            paid = grandTotal;
            due = 0;
        } else if (data.payment_status === 'credit') {
            paid = 0;
            due = grandTotal;
        } else {
            const rawPaid = parseFloat(data.paid_amount) || 0;
            paid = Math.min(grandTotal, Math.max(0, rawPaid));
            due = Math.max(0, grandTotal - paid);
        }

        return { paid, due };
    }, [grandTotals.grandTotal, data.payment_status, data.paid_amount]);

    const handleSubmitSale = (e) => {
        if (e && typeof e.preventDefault === 'function') {
            e.preventDefault();
        }

        // Validate items
        const validItems = data.items.filter(item => item.product_id);
        if (validItems.length === 0) {
            toast.error('Please select at least one product before saving invoice.');
            return;
        }

        const invalidItem = data.items.find(item => {
            const product = products.find(p => String(p.id) === String(item.product_id));
            return !item.product_id || parseQty(item.qty, product?.unit) <= 0;
        });
        if (invalidItem) {
            toast.error('Please select valid products and positive quantity for all items.');
            return;
        }

        post(route('sales.store'), {
            onSuccess: () => {
                toast.success('Sale invoice created successfully!');
            },
            onError: (err) => {
                console.log(err);
                // Show the server's reason (e.g. "Soap is sold in pieces, so the quantity must be a whole number.").
                const qtyError = Object.entries(err).find(([key]) => key.endsWith('.qty'))?.[1];
                toast.error(qtyError || 'Failed to create sale invoice. Please check inputs.');
            }
        });
    };

    // Keyboard Shortcuts Listener (Strictly Alt + Key only, NO function keys)
    useEffect(() => {
        const handleKeyDown = (e) => {
            // Escape: Close help modal
            if (e.key === 'Escape') {
                if (showShortcutsModal) {
                    e.preventDefault();
                    e.stopPropagation();
                    setShowShortcutsModal(false);
                    return;
                }
            }

            // Must have Alt key pressed
            if (!e.altKey) return;

            const code = e.code || '';
            const key = (e.key || '').toLowerCase();
            const isMatch = (targetCode, targetChar) => code === targetCode || key === targetChar;

            // Alt + H: Toggle shortcuts guide modal
            if (isMatch('KeyH', 'h')) {
                e.preventDefault();
                e.stopPropagation();
                setShowShortcutsModal(prev => !prev);
                return;
            }

            // Alt + P: Focus Quick Add Product
            if (isMatch('KeyP', 'p')) {
                e.preventDefault();
                e.stopPropagation();
                quickProductSelectRef.current?.focus();
                return;
            }

            // Alt + C: Focus Customer selector
            if (isMatch('KeyC', 'c')) {
                e.preventDefault();
                e.stopPropagation();
                customerSelectRef.current?.focus();
                return;
            }

            // Alt + S: Submit / Complete Sale
            if (isMatch('KeyS', 's')) {
                e.preventDefault();
                e.stopPropagation();
                handleSubmitSale();
                return;
            }

            // Alt + N: Add Another Product Row
            if (isMatch('KeyN', 'n')) {
                e.preventDefault();
                e.stopPropagation();
                addItemRow();
                toast.success('New product row added');
                return;
            }

            // Alt + D: Focus Overall Order Discount
            if (isMatch('KeyD', 'd')) {
                e.preventDefault();
                e.stopPropagation();
                orderDiscountRef.current?.focus();
                orderDiscountRef.current?.select?.();
                return;
            }

            // Alt + 1: Full Paid
            if (isMatch('Digit1', '1')) {
                e.preventDefault();
                e.stopPropagation();
                setData('payment_status', 'full_paid');
                toast('Payment status: Full Paid', { icon: '💳' });
                return;
            }

            // Alt + 2: Partial Paid
            if (isMatch('Digit2', '2')) {
                e.preventDefault();
                e.stopPropagation();
                setData('payment_status', 'partially_paid');
                toast('Payment status: Partial', { icon: '📝' });
                setTimeout(() => {
                    paidAmountRef.current?.focus();
                    paidAmountRef.current?.select?.();
                }, 80);
                return;
            }

            // Alt + 3: Credit / Due
            if (isMatch('Digit3', '3')) {
                e.preventDefault();
                e.stopPropagation();
                setData('payment_status', 'credit');
                toast('Payment status: Credit / Due', { icon: '⏳' });
                return;
            }
        };

        window.addEventListener('keydown', handleKeyDown, true);
        return () => window.removeEventListener('keydown', handleKeyDown, true);
    }, [showShortcutsModal, data, products]);

    // Price-rule / custom-rate hints shown under the rate input (table and mobile cards).
    const renderRateHints = (item, itemProduct) => {
        const hasFixedPrice = getFixedPrice(itemProduct, selectedCustomer) !== null;
        const listRate = getListRate(itemProduct, selectedCustomer);
        return (
        <>
            {hasFixedPrice && (
                <span className="mt-1 block truncate rounded border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 text-[10px] text-indigo-700">
                    Fixed price
                </span>
            )}
            {itemProduct && !hasFixedPrice && selectedCustomer?.group && selectedCustomer.group.is_active && (
                <div className="mt-1">
                    {parseInt(selectedCustomer.group.discount_type) === 3 && (
                        <span className="text-[10px] text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200 block truncate">
                            🏷️ {selectedCustomer.group.name} rate
                        </span>
                    )}
                    {parseInt(selectedCustomer.group.discount_type) === 1 && (
                        <span className="text-[10px] text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200 block truncate">
                            🏷️ {selectedCustomer.group.name} ({parseFloat(selectedCustomer.group.discount_value)}% off)
                        </span>
                    )}
                    {parseInt(selectedCustomer.group.discount_type) === 2 && (
                        <span className="text-[10px] text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200 block truncate">
                            🏷️ {selectedCustomer.group.name} (-₹{parseFloat(selectedCustomer.group.discount_value).toFixed(2)})
                        </span>
                    )}
                </div>
            )}
            {itemProduct && item.rate !== '' && (parseFloat(item.rate) > listRate) && (
                <span className="text-[10px] text-emerald-600 block mt-0.5 font-sans font-medium whitespace-nowrap">
                    +₹{(parseFloat(item.rate) - listRate).toFixed(2)} above list
                </span>
            )}
            {itemProduct && item.rate !== '' && (parseFloat(item.rate) < listRate) && (hasFixedPrice || !selectedCustomer?.group || !selectedCustomer.group.is_active) && (
                <span className="text-[10px] text-amber-600 block mt-0.5 font-sans whitespace-nowrap">
                    -₹{(listRate - parseFloat(item.rate)).toFixed(2)} below list
                </span>
            )}
        </>
        );
    };

    // Product pickers list each family's sizes together under one heading.
    const productOptions = useMemo(() => groupFamiliesTogether(products), [products]);

    // Sizes of each family (in size order), for the size buttons on item rows.
    const familySizes = useMemo(() => {
        const map = {};
        for (const p of products) {
            if (p.product_family_id) (map[p.product_family_id] ||= []).push(p);
        }
        for (const id in map) map[id] = sortSizes(map[id]);
        return map;
    }, [products]);

    const renderSizeButtons = (idx, itemProduct) => {
        const sizes = itemProduct?.product_family_id ? familySizes[itemProduct.product_family_id] : null;
        if (!sizes || sizes.length < 2) return null;
        return (
            <div className="mt-2 flex flex-wrap items-center gap-1.5">
                <span className="text-[10px] font-semibold uppercase text-gray-400">Size</span>
                {sizes.map((size) => {
                    const active = String(size.id) === String(itemProduct.id);
                    const outOfStock = (parseFloat(size.purchased_packets) || 0) <= 0;
                    return (
                        <button
                            key={size.id}
                            type="button"
                            onClick={() => !active && updateItemRow(idx, 'product_id', size.id)}
                            title={`${size.name} · ₹${size.selling_rate}${isLoose(size.unit) ? perUnit(size.unit) : ''} · stock ${formatQty(size.purchased_packets, size.unit)}`}
                            className={`rounded-md px-2 py-1 text-[11px] font-semibold transition-colors ${
                                active
                                    ? 'bg-indigo-600 text-white shadow-sm'
                                    : outOfStock
                                    ? 'bg-gray-50 text-gray-400 line-through ring-1 ring-gray-200 hover:bg-gray-100'
                                    : 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-indigo-50 hover:text-indigo-700 hover:ring-indigo-300'
                            }`}
                        >
                            {size.variant_label || size.name}
                        </button>
                    );
                })}
            </div>
        );
    };

    const getRowValues = (item) => {
        const itemProduct = products.find(p => String(p.id) === String(item.product_id));
        const defaultRate = itemProduct ? getListRate(itemProduct, selectedCustomer) : 0;
        const rate = (item.rate !== undefined && item.rate !== '' && !isNaN(parseFloat(item.rate)))
            ? parseFloat(item.rate)
            : defaultRate;
        const qty = parseQty(item.qty, itemProduct?.unit);
        const itemDisc = parseFloat(item.discount) || 0;
        const totalItemDisc = itemDisc + grandTotals.splitDiscountPerItem;
        const lineTotal = itemProduct ? Math.max(0, (qty * rate) - totalItemDisc) : 0;
        return { itemProduct, qty, lineTotal };
    };

    return (
        <AuthenticatedLayout header="Record New Sale">
            <Head title="Create Sale Invoice" />

            <div className="mx-auto w-full sm:px-6 lg:px-8 py-6">
                {/* Header Action Bar */}
                <div className="flex flex-col md:flex-row items-start md:items-center justify-between mb-6 gap-4">
                    <div className="flex items-center space-x-3">
                        <Link
                            href={route('sales.index')}
                            className="p-2.5 rounded-lg bg-white border border-gray-200 text-gray-600 hover:text-gray-900 hover:bg-gray-50 transition-colors shadow-sm"
                            title="Back to Sales List"
                        >
                            <FaArrowLeft size={16} />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900 flex items-center">
                                <FaReceipt className="mr-2 text-indigo-600" /> New Sale Invoice
                            </h1>
                            <p className="text-xs text-gray-500">Record a new sale transaction for multiple products</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowShortcutsModal(true)}
                        className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 transition-colors shadow-2xs text-xs font-semibold"
                        title="View keyboard shortcuts (Alt+H)"
                    >
                        <FaKeyboard size={14} />
                        <span>Shortcuts</span>
                        <kbd className="ml-1 px-1.5 py-0.5 text-[10px] bg-white border border-indigo-200 rounded font-mono font-bold text-indigo-600 shadow-2xs">
                            Alt + H
                        </kbd>
                    </button>
                </div>

                <form onSubmit={handleSubmitSale}>
                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        {/* Main Billing Section (Left 2 Columns) */}
                        <div className="lg:col-span-2 space-y-6">
                            {/* Customer & Sale Date Details */}
                            <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                                <h2 className="text-sm font-bold text-gray-800 uppercase tracking-wider mb-4 flex items-center">
                                    <FaUser className="mr-2 text-indigo-500" /> Customer & Invoice Info
                                </h2>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label htmlFor="sale_date" className="block text-xs font-medium text-gray-700 mb-1">
                                            Sale Date <span className="text-red-500">*</span>
                                        </label>
                                        <div className="relative">
                                            <input
                                                type="date"
                                                id="sale_date"
                                                className="w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-sm pl-9"
                                                value={data.sale_date}
                                                onChange={(e) => setData('sale_date', e.target.value)}
                                                required
                                            />
                                            <FaCalendarAlt className="absolute left-3 top-3 text-gray-400" size={14} />
                                        </div>
                                        {errors.sale_date && (
                                            <p className="text-xs text-red-600 mt-1">{errors.sale_date}</p>
                                        )}
                                    </div>

                                    <div>
                                        <div className="flex items-center justify-between mb-1">
                                            <label htmlFor="customer_id" className="flex items-center gap-1.5 text-xs font-medium text-gray-700">
                                                <span>Customer Name</span>
                                                <kbd className="px-1.5 py-0.5 text-[10px] bg-gray-100 text-gray-600 rounded border border-gray-300 font-mono font-bold whitespace-nowrap shrink-0" title="Press Alt+C">
                                                    Alt+C
                                                </kbd>
                                            </label>
                                            <a
                                                href={route('coustomers.create')}
                                                target="_blank"
                                                onClick={() => { customerTabOpened.current = true; }}
                                                className="text-[11px] text-indigo-600 hover:text-indigo-800 font-semibold flex items-center gap-1 transition-colors"
                                                title="Add new customer (opens in new tab)"
                                            >
                                                <FaPlus size={9} /> New Customer
                                            </a>
                                        </div>
                                        <SearchableSelect
                                            ref={customerSelectRef}
                                            id="customer_id"
                                            options={customers}
                                            value={data.customer_id}
                                            onChange={handleCustomerChange}
                                            placeholder="Walk-in / Cash Customer"
                                            searchPlaceholder="Search customer by name, phone, shop... (Alt+C)"
                                            emptyOption={{ id: '', name: 'Walk-in / Cash Customer', subtitle: 'Standard counter sale (no customer account)' }}
                                            icon={FaUser}
                                            error={Boolean(errors.customer_id)}
                                        />
                                        {errors.customer_id && (
                                            <p className="text-xs text-red-600 mt-1">{errors.customer_id}</p>
                                        )}

                                        {/* Owners choose who gets credit (commission) for this sale */}
                                        {staff.length > 0 && (
                                            <div className="mt-3">
                                                <label htmlFor="sold_by" className="text-xs font-medium text-gray-700 block mb-1">Sold by (for commission)</label>
                                                <select
                                                    id="sold_by"
                                                    value={data.sold_by}
                                                    onChange={(e) => setData('sold_by', e.target.value)}
                                                    className="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-2xs text-sm"
                                                >
                                                    <option value="">Owner (me)</option>
                                                    {staff.map((s) => (
                                                        <option key={s.id} value={s.id}>
                                                            {s.name}{s.earns_commission ? ' · earns commission' : ''}
                                                        </option>
                                                    ))}
                                                </select>
                                                {errors.sold_by && <p className="text-xs text-red-600 mt-1">{errors.sold_by}</p>}
                                            </div>
                                        )}

                                        {/* Selected Customer Quick Info Card */}
                                        {selectedCustomer && (
                                            <div className="mt-2.5 p-3 bg-indigo-50/70 rounded-lg border border-indigo-100 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2 animate-in fade-in duration-150">
                                                <div className="min-w-0">
                                                    <div className="font-bold text-gray-900 flex items-center gap-1.5 flex-wrap">
                                                        <span>{selectedCustomer.name}</span>
                                                        {selectedCustomer.shop_name && (
                                                            <span className="text-[10px] bg-indigo-100 text-indigo-800 font-medium px-1.5 py-0.5 rounded">
                                                                {selectedCustomer.shop_name}
                                                            </span>
                                                        )}
                                                        {selectedCustomer.group && (
                                                            <span className="text-[10px] bg-purple-100 text-purple-800 font-bold px-2 py-0.5 rounded border border-purple-200 flex items-center gap-1">
                                                                🏷️ {selectedCustomer.group.name}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-[11px] text-gray-600 mt-1 flex flex-wrap items-center gap-3">
                                                        {selectedCustomer.phone && (
                                                            <span className="font-mono text-gray-700 font-medium">📞 {selectedCustomer.phone}</span>
                                                        )}
                                                        {selectedCustomer.email && (
                                                            <span className="text-gray-500">✉️ {selectedCustomer.email}</span>
                                                        )}
                                                        {selectedCustomer.group && (
                                                            <span className="text-[11px] font-semibold text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-100">
                                                                {parseInt(selectedCustomer.group.discount_type) === 3 && 'Group rate applied'}
                                                                {parseInt(selectedCustomer.group.discount_type) === 1 && `Rule: ${parseFloat(selectedCustomer.group.discount_value)}% Discount off Retail`}
                                                                {parseInt(selectedCustomer.group.discount_type) === 2 && `Rule: Flat ₹${parseFloat(selectedCustomer.group.discount_value).toFixed(2)} Discount off Retail`}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                                <a
                                                    href={route('coustomers.edit', selectedCustomer.id)}
                                                    target="_blank"
                                                    onClick={() => { customerTabOpened.current = true; }}
                                                    className="text-[11px] text-indigo-600 hover:text-indigo-800 font-semibold shrink-0"
                                                >
                                                    View / Edit Profile →
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Cart / Products Items Section */}
                            <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm">
                                {/* Zero-height ruler: the width available to the item list */}
                                <div ref={itemsRef} aria-hidden="true" />
                                <div className="flex items-center justify-between mb-4">
                                    <h2 className="text-sm font-bold text-gray-800 uppercase tracking-wider flex items-center">
                                        <FaBoxes className="mr-2 text-indigo-500" /> Product Items ({data.items.length})
                                    </h2>
                                </div>

                                {/* Quick Add Product Bar */}
                                {products.length > 0 && (
                                    <div className="bg-indigo-50/60 p-3.5 rounded-xl border border-indigo-100 mb-4">
                                        <div className="flex items-center gap-1.5 mb-1.5">
                                            <span className="text-xs font-bold text-indigo-900">Quick Add Product to Cart</span>
                                            <kbd className="px-1.5 py-0.5 text-[10px] bg-indigo-100 text-indigo-700 rounded border border-indigo-200 font-mono font-bold" title="Press Alt+P">
                                                Alt + P
                                            </kbd>
                                        </div>
                                        <SearchableSelect
                                            ref={quickProductSelectRef}
                                            options={productOptions}
                                            value={quickSelectedProductId}
                                            onChange={(val) => {
                                                if (val) {
                                                    handleAddQuickProduct(val);
                                                } else {
                                                    setQuickSelectedProductId('');
                                                }
                                            }}
                                            placeholder="Search product name, description... (Press Alt+P to focus, Enter to select)"
                                        />
                                    </div>
                                )}

                                {products.length === 0 ? (
                                    <div className="text-center py-8 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                                        <p className="text-sm text-red-600 font-medium">No products available in your Dokan.</p>
                                        <p className="text-xs text-gray-500 mt-1">Please add products first under the Products page.</p>
                                    </div>
                                ) : data.items.length === 0 ? (
                                    <div className="text-center py-10 bg-gray-50/70 rounded-xl border border-dashed border-gray-200">
                                        <FaBoxes className="mx-auto text-gray-300 mb-2" size={32} />
                                        <p className="text-sm font-semibold text-gray-700">No products added yet</p>
                                        <p className="text-xs text-gray-400 mt-1 max-w-sm mx-auto">
                                            Search above with <kbd className="px-1.5 py-0.5 bg-white border border-gray-200 rounded font-mono font-bold text-indigo-600 shadow-2xs">Alt+P</kbd> to add items, or add an item row manually.
                                        </p>
                                        <button
                                            type="button"
                                            onClick={addItemRow}
                                            className="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                                        >
                                            <FaPlus size={10} /> Add Product Row
                                            <kbd className="ml-1 px-1 py-0.2 bg-white border border-indigo-200 rounded font-mono text-[10px] text-indigo-600">Alt+N</kbd>
                                        </button>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {/* Items table (wide list) */}
                                        {!useCards && (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-left text-sm">
                                                <thead>
                                                    <tr className="bg-gray-50 border-b border-gray-200 text-xs uppercase font-semibold text-gray-500">
                                                        <th className="py-2.5 px-3 w-10">#</th>
                                                        <th className="py-2.5 px-3 min-w-[220px]">Product & Description</th>
                                                        <th className="py-2.5 px-3 w-28">Rate</th>
                                                        <th className="py-2.5 px-3 w-28">Qty</th>
                                                        <th className="py-2.5 px-3 w-28">Item Disc (₹)</th>
                                                        <th className="py-2.5 px-3 w-32 text-right">Subtotal</th>
                                                        <th className="py-2.5 px-3 w-12 text-center"></th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-gray-100">
                                                    {data.items.map((item, idx) => {
                                                        const { itemProduct, qty, lineTotal } = getRowValues(item);

                                                        return (
                                                            <tr key={idx} className="hover:bg-gray-50/50 transition-colors align-top">
                                                                <td className="py-3 px-3 text-xs text-gray-400 font-mono">{idx + 1}</td>
                                                                <td className="py-3 px-3">
                                                                    <SearchableSelect
                                                                        options={productOptions}
                                                                        value={item.product_id}
                                                                        onChange={(val) => updateItemRow(idx, 'product_id', val)}
                                                                        placeholder="Search product name, description..."
                                                                    />
                                                                    {renderSizeButtons(idx, itemProduct)}
                                                                    {itemProduct && (
                                                                        <div className="mt-2 p-2.5 bg-gray-50 rounded-lg border border-gray-200 space-y-1">
                                                                            <div className="font-bold text-gray-900 text-xs">{itemProduct.name}</div>
                                                                            {itemProduct.description ? (
                                                                                <div className="text-[11px] text-gray-600 italic leading-snug">
                                                                                    {itemProduct.description}
                                                                                </div>
                                                                            ) : (
                                                                                <div className="text-[11px] text-gray-400 italic">No description available</div>
                                                                            )}
                                                                            <div className="text-[10px] text-gray-500 font-mono pt-1 border-t border-gray-200 flex justify-between">
                                                                                <span>{isLoose(itemProduct.unit) ? `${cleanQty(qty)} ${itemProduct.unit} · ₹${getListRate(itemProduct, selectedCustomer)}${perUnit(itemProduct.unit)}` : `${qty * itemProduct.packet_size} pcs total`}</span>
                                                                                <span>Stock: {formatQty(itemProduct.purchased_packets, itemProduct.unit)}</span>
                                                                            </div>
                                                                        </div>
                                                                    )}
                                                                </td>
                                                                <td className="py-3 px-3">
                                                                    <div className="relative">
                                                                        <span className="absolute inset-y-0 left-0 pl-2 flex items-center text-gray-400 text-xs">₹</span>
                                                                        <input
                                                                            type="number"
                                                                            step="0.01"
                                                                            min="0"
                                                                            className="w-full min-w-[5.5rem] pl-5 pr-1 border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-xs font-mono font-semibold text-gray-800"
                                                                            value={item.rate !== undefined && item.rate !== null ? item.rate : (itemProduct ? getListRate(itemProduct, selectedCustomer) : '')}
                                                                            onChange={(e) => updateItemRow(idx, 'rate', e.target.value)}
                                                                            placeholder={itemProduct ? String(getListRate(itemProduct, selectedCustomer)) : '0.00'}
                                                                            title="Price list rate is default. You can edit this rate to sell at a custom or higher price."
                                                                        />
                                                                    </div>
                                                                    {renderRateHints(item, itemProduct)}
                                                                </td>
                                                                <td className="py-3 px-3">
                                                                    <input
                                                                        type="number"
                                                                        min={qtyMin(itemProduct?.unit)}
                                                                        step={qtyStep(itemProduct?.unit)}
                                                                        className="w-full min-w-[5.5rem] px-2 border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-xs font-mono"
                                                                        value={item.qty}
                                                                        onChange={(e) => updateItemRow(idx, 'qty', e.target.value)}
                                                                        required
                                                                    />
                                                                    <span className="mt-0.5 block text-[10px] text-gray-500">{isLoose(itemProduct?.unit) ? itemProduct.unit : 'packets'}</span>
                                                                </td>
                                                                <td className="py-3 px-3">
                                                                    <input
                                                                        type="number"
                                                                        step="0.01"
                                                                        min="0"
                                                                        className="w-full min-w-[5.5rem] px-2 border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-xs font-mono"
                                                                        value={item.discount}
                                                                        onChange={(e) => updateItemRow(idx, 'discount', e.target.value)}
                                                                    />
                                                                    {grandTotals.splitDiscountPerItem > 0 && (
                                                                        <span className="text-[10px] text-amber-600 block mt-0.5 font-sans">
                                                                            +₹{grandTotals.splitDiscountPerItem.toFixed(2)} order disc
                                                                        </span>
                                                                    )}
                                                                </td>
                                                                <td className="py-3 px-3 font-mono font-bold text-emerald-700 text-right">
                                                                    ₹{lineTotal.toFixed(2)}
                                                                </td>
                                                                <td className="py-3 px-3 text-center">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => removeItemRow(idx)}
                                                                        className="p-1.5 rounded-md text-red-500 hover:bg-red-50 hover:text-red-700 transition-colors"
                                                                        title="Remove item"
                                                                    >
                                                                        <FaTrash size={13} />
                                                                    </button>
                                                                </td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </table>
                                        </div>
                                        )}

                                        {/* Item cards (narrow list) */}
                                        {useCards && (
                                        <div className="space-y-3">
                                            {data.items.map((item, idx) => {
                                                const { itemProduct, qty, lineTotal } = getRowValues(item);

                                                return (
                                                    <div key={idx} className="rounded-xl border border-gray-200 bg-white p-3 shadow-2xs">
                                                        <div className="flex items-center justify-between mb-2">
                                                            <span className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Item {idx + 1}</span>
                                                            <button
                                                                type="button"
                                                                onClick={() => removeItemRow(idx)}
                                                                className="flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-red-500 hover:bg-red-50 hover:text-red-700"
                                                                title="Remove item"
                                                            >
                                                                <FaTrash size={11} /> Remove
                                                            </button>
                                                        </div>

                                                        <SearchableSelect
                                                            options={productOptions}
                                                            value={item.product_id}
                                                            onChange={(val) => updateItemRow(idx, 'product_id', val)}
                                                            placeholder="Search product..."
                                                        />
                                                        {renderSizeButtons(idx, itemProduct)}

                                                        {itemProduct && (
                                                            <div className="mt-2 rounded-lg border border-gray-200 bg-gray-50 p-2.5">
                                                                <div className="text-xs font-bold text-gray-900">{itemProduct.name}</div>
                                                                {itemProduct.description && (
                                                                    <div className="text-[11px] italic leading-snug text-gray-600">{itemProduct.description}</div>
                                                                )}
                                                                <div className="mt-1 flex justify-between border-t border-gray-200 pt-1 font-mono text-[10px] text-gray-500">
                                                                    <span>{isLoose(itemProduct.unit) ? `${cleanQty(qty)} ${itemProduct.unit} · ₹${getListRate(itemProduct, selectedCustomer)}${perUnit(itemProduct.unit)}` : `${qty * itemProduct.packet_size} pcs total`}</span>
                                                                    <span>Stock: {formatQty(itemProduct.purchased_packets, itemProduct.unit)}</span>
                                                                </div>
                                                            </div>
                                                        )}

                                                        <div className="mt-3 grid grid-cols-3 gap-2">
                                                            <label className="block">
                                                                <span className="mb-1 block text-[10px] font-semibold uppercase text-gray-500">Rate{perUnit(itemProduct?.unit)}</span>
                                                                <div className="relative">
                                                                    <span className="absolute inset-y-0 left-0 flex items-center pl-2 text-xs text-gray-400">₹</span>
                                                                    <input
                                                                        type="number"
                                                                        inputMode="decimal"
                                                                        step="0.01"
                                                                        min="0"
                                                                        className="w-full rounded-md border-gray-300 pl-5 pr-1 text-xs font-mono font-semibold text-gray-800 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                                        value={item.rate !== undefined && item.rate !== null ? item.rate : (itemProduct ? getListRate(itemProduct, selectedCustomer) : '')}
                                                                        onChange={(e) => updateItemRow(idx, 'rate', e.target.value)}
                                                                        placeholder={itemProduct ? String(getListRate(itemProduct, selectedCustomer)) : '0.00'}
                                                                    />
                                                                </div>
                                                            </label>
                                                            <label className="block">
                                                                <span className="mb-1 block text-[10px] font-semibold uppercase text-gray-500">{isLoose(itemProduct?.unit) ? `Qty (${itemProduct.unit})` : 'Packets'}</span>
                                                                <input
                                                                    type="number"
                                                                    inputMode={isLoose(itemProduct?.unit) ? 'decimal' : 'numeric'}
                                                                    min={qtyMin(itemProduct?.unit)}
                                                                    step={qtyStep(itemProduct?.unit)}
                                                                    className="w-full rounded-md border-gray-300 px-2 text-xs font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                                    value={item.qty}
                                                                    onChange={(e) => updateItemRow(idx, 'qty', e.target.value)}
                                                                    required
                                                                />
                                                            </label>
                                                            <label className="block">
                                                                <span className="mb-1 block text-[10px] font-semibold uppercase text-gray-500">Disc (₹)</span>
                                                                <input
                                                                    type="number"
                                                                    inputMode="decimal"
                                                                    step="0.01"
                                                                    min="0"
                                                                    className="w-full rounded-md border-gray-300 px-2 text-xs font-mono shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                                    value={item.discount}
                                                                    onChange={(e) => updateItemRow(idx, 'discount', e.target.value)}
                                                                />
                                                            </label>
                                                        </div>

                                                        <div className="mt-1">
                                                            {renderRateHints(item, itemProduct)}
                                                            {grandTotals.splitDiscountPerItem > 0 && (
                                                                <span className="mt-0.5 block text-[10px] text-amber-600">
                                                                    +₹{grandTotals.splitDiscountPerItem.toFixed(2)} order disc
                                                                </span>
                                                            )}
                                                        </div>

                                                        <div className="mt-3 flex items-center justify-between border-t border-gray-100 pt-2">
                                                            <span className="text-xs font-medium text-gray-500">Subtotal</span>
                                                            <span className="font-mono text-sm font-bold text-emerald-700">₹{lineTotal.toFixed(2)}</span>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                        )}

                                        <div className="pt-2">
                                            <button
                                                type="button"
                                                onClick={addItemRow}
                                                className="w-full py-2.5 bg-gray-50 hover:bg-gray-100 border border-dashed border-gray-300 text-gray-700 text-xs font-semibold rounded-lg flex items-center justify-center gap-2 transition-colors"
                                            >
                                                <span className="flex items-center">
                                                    <FaPlus className="mr-1.5" size={11} /> Add Another Product Row
                                                </span>
                                                <kbd className="px-1.5 py-0.5 text-[10px] bg-white border border-gray-300 rounded font-mono text-gray-600 font-bold shadow-2xs">
                                                    Alt + N
                                                </kbd>
                                            </button>
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Order Summary & Completion Sidebar (Right Column) */}
                        <div className="space-y-6">
                            <div className="bg-white p-5 rounded-xl border border-gray-200 shadow-sm sticky top-6">
                                <h2 className="text-sm font-bold text-gray-800 uppercase tracking-wider mb-4 border-b pb-2 flex items-center">
                                    <FaShoppingCart className="mr-2 text-indigo-500" /> Invoice Summary
                                </h2>

                                <div className="space-y-3 text-sm text-gray-600">
                                    <div className="flex justify-between items-center">
                                        <span>Total Product Items</span>
                                        <span className="font-semibold text-gray-900">{data.items.length}</span>
                                    </div>
                                    <div className="flex justify-between items-center">
                                        <span>Total Packets</span>
                                        <span className="font-semibold text-gray-900">{grandTotals.totalPackets} pkt(s)</span>
                                    </div>
                                    <div className="flex justify-between items-center">
                                        <span>Total Pieces</span>
                                        <span className="font-semibold text-gray-900">{grandTotals.totalPieces} pcs</span>
                                    </div>
                                    {Object.entries(grandTotals.looseTotals).map(([unit, qty]) => (
                                        <div key={unit} className="flex justify-between items-center">
                                            <span>Total Loose ({unit})</span>
                                            <span className="font-semibold text-gray-900">{formatQty(qty, unit)}</span>
                                        </div>
                                    ))}
                                    <div className="flex justify-between items-center pt-2 border-t border-gray-100">
                                        <span>Gross Subtotal</span>
                                        <span className="font-mono font-medium text-gray-900">₹{grandTotals.subtotal.toFixed(2)}</span>
                                    </div>

                                    {/* Overall Order Discount Input Box */}
                                    <div className="pt-2 border-t border-gray-100">
                                        <div className="flex items-center justify-between mb-1">
                                            <label htmlFor="order_discount" className="text-xs font-semibold text-indigo-900 flex items-center">
                                                <FaTag className="mr-1 text-indigo-500" size={11} /> Overall Order Discount (₹)
                                            </label>
                                            <kbd className="px-1.5 py-0.5 text-[10px] bg-indigo-50 border border-indigo-200 rounded font-mono text-indigo-700 font-bold shadow-2xs" title="Press Alt+D">
                                                Alt + D
                                            </kbd>
                                        </div>
                                        <input
                                            ref={orderDiscountRef}
                                            type="number"
                                            id="order_discount"
                                            step="0.01"
                                            min="0"
                                            placeholder="0.00"
                                            className="w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500 text-sm font-mono"
                                            value={data.order_discount}
                                            onChange={(e) => setData('order_discount', e.target.value)}
                                        />
                                        {grandTotals.overallOrderDiscount > 0 && (
                                            <p className="text-[11px] text-indigo-600 mt-1 font-medium">
                                                Splits ₹{grandTotals.splitDiscountPerItem.toFixed(2)} discount per product ({data.items.length} items)
                                            </p>
                                        )}
                                    </div>

                                    {/* Total Discounts Display */}
                                    <div className="flex justify-between items-center text-red-600 text-xs font-semibold pt-1">
                                        <span>Total Combined Discount</span>
                                        <span className="font-mono text-sm">- ₹{grandTotals.totalDiscount.toFixed(2)}</span>
                                    </div>

                                    {/* Grand Total Highlight Box */}
                                    <div className="bg-emerald-50 p-4 rounded-xl border border-emerald-200 mt-4 text-emerald-950">
                                        <span className="text-xs uppercase font-bold tracking-wider block text-emerald-800">
                                            Grand Total Payable
                                        </span>
                                        <div className="text-3xl font-extrabold text-emerald-700 mt-1 flex items-center">
                                            <FaRupeeSign className="text-2xl mr-1" />
                                            {grandTotals.grandTotal.toFixed(2)}
                                        </div>
                                    </div>

                                    {/* Payment Status Selection */}
                                    <div className="pt-4 border-t border-gray-200">
                                        <label className="block text-xs font-bold text-gray-800 uppercase tracking-wider mb-2">
                                            Payment Status <span className="text-red-500">*</span>
                                        </label>
                                        <div className="grid grid-cols-3 gap-1.5 text-xs mb-3">
                                            <button
                                                type="button"
                                                onClick={() => setData('payment_status', 'full_paid')}
                                                className={`py-2 px-1.5 rounded-lg font-bold border transition-colors flex flex-col items-center justify-center gap-0.5 ${data.payment_status === 'full_paid' ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'}`}
                                            >
                                                <span>Full Paid</span>
                                                <kbd className={`text-[9px] font-mono px-1 py-0.2 rounded font-semibold ${data.payment_status === 'full_paid' ? 'bg-emerald-700 text-emerald-100' : 'bg-gray-200 text-gray-600'}`}>
                                                    Alt + 1
                                                </kbd>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setData('payment_status', 'partially_paid');
                                                    setTimeout(() => {
                                                        paidAmountRef.current?.focus();
                                                        paidAmountRef.current?.select?.();
                                                    }, 80);
                                                }}
                                                className={`py-2 px-1.5 rounded-lg font-bold border transition-colors flex flex-col items-center justify-center gap-0.5 ${data.payment_status === 'partially_paid' ? 'bg-amber-500 text-white border-amber-500 shadow-xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'}`}
                                            >
                                                <span>Partial</span>
                                                <kbd className={`text-[9px] font-mono px-1 py-0.2 rounded font-semibold ${data.payment_status === 'partially_paid' ? 'bg-amber-600 text-amber-100' : 'bg-gray-200 text-gray-600'}`}>
                                                    Alt + 2
                                                </kbd>
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setData('payment_status', 'credit')}
                                                className={`py-2 px-1.5 rounded-lg font-bold border transition-colors flex flex-col items-center justify-center gap-0.5 ${data.payment_status === 'credit' ? 'bg-red-600 text-white border-red-600 shadow-xs' : 'bg-gray-50 text-gray-700 border-gray-200 hover:bg-gray-100'}`}
                                            >
                                                <span>Credit / Due</span>
                                                <kbd className={`text-[9px] font-mono px-1 py-0.2 rounded font-semibold ${data.payment_status === 'credit' ? 'bg-red-700 text-red-100' : 'bg-gray-200 text-gray-600'}`}>
                                                    Alt + 3
                                                </kbd>
                                            </button>
                                        </div>

                                        {data.payment_status === 'partially_paid' && (
                                            <div className="bg-amber-50 p-3 rounded-lg border border-amber-200 space-y-2 text-xs">
                                                <div>
                                                    <div className="flex items-center justify-between mb-1">
                                                        <label htmlFor="paid_amount" className="font-bold text-amber-900">
                                                            Amount Paid Now (₹)
                                                        </label>
                                                        <kbd className="px-1.5 py-0.2 text-[9px] bg-amber-100 text-amber-800 rounded border border-amber-200 font-mono">
                                                            Alt + 2
                                                        </kbd>
                                                    </div>
                                                    <input
                                                        ref={paidAmountRef}
                                                        type="number"
                                                        id="paid_amount"
                                                        step="0.01"
                                                        min="0"
                                                        max={grandTotals.grandTotal}
                                                        placeholder="0.00"
                                                        className="w-full border-amber-300 rounded-md shadow-xs focus:ring-amber-500 focus:border-amber-500 font-mono text-sm"
                                                        value={data.paid_amount}
                                                        onChange={(e) => setData('paid_amount', e.target.value)}
                                                    />
                                                </div>
                                                <div className="flex justify-between items-center pt-1 text-amber-950 font-semibold">
                                                    <span>Remaining Due Balance:</span>
                                                    <span className="font-mono text-red-600 font-bold text-sm">
                                                        ₹{paymentBreakdown.due.toFixed(2)}
                                                    </span>
                                                </div>
                                            </div>
                                        )}

                                        {data.payment_status !== 'credit' && (
                                            <div className="mt-3">
                                                <PaidByPicker value={data.paid_by} onChange={(value) => setData('paid_by', value)} />
                                            </div>
                                        )}

                                        {data.payment_status === 'credit' && (
                                            <div className="bg-red-50 p-3 rounded-lg border border-red-200 text-xs text-red-900 flex justify-between items-center">
                                                <span>Total Customer Due:</span>
                                                <span className="font-mono font-bold text-red-700 text-sm">
                                                    ₹{paymentBreakdown.due.toFixed(2)}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-6 space-y-3">
                                    <PrimaryButton
                                        type="submit"
                                        disabled={processing || products.length === 0 || !data.items.some(i => i.product_id)}
                                        className="w-full py-3 justify-center text-sm font-bold shadow-md bg-emerald-600 hover:bg-emerald-700 flex items-center justify-center gap-2"
                                    >
                                        <FaShoppingCart className="mr-1" />
                                        <span>Complete & Save Sale</span>
                                        <kbd className="ml-1 px-1.5 py-0.5 text-[10px] bg-emerald-800 text-emerald-100 rounded border border-emerald-500/50 font-mono font-bold shadow-xs">
                                            Alt + S
                                        </kbd>
                                    </PrimaryButton>

                                    <Link
                                        href={route('sales.index')}
                                        className="w-full block text-center py-2.5 text-xs text-gray-500 hover:text-gray-800 font-medium"
                                    >
                                        Cancel & Return
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                {/* Keyboard Shortcuts Help Modal (Alt+H) */}
                {showShortcutsModal && (
                    <div
                        className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4 animate-in fade-in duration-150"
                        onClick={() => setShowShortcutsModal(false)}
                    >
                        <div
                            className="bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-lg w-full p-6 animate-in zoom-in-95 duration-150"
                            onClick={(e) => e.stopPropagation()}
                        >
                            <div className="flex items-center justify-between pb-3 border-b border-gray-100">
                                <div className="flex items-center gap-2.5">
                                    <div className="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                                        <FaKeyboard size={18} />
                                    </div>
                                    <div>
                                        <h3 className="text-base font-bold text-gray-900">Billing Keyboard Shortcuts</h3>
                                        <p className="text-xs text-gray-500">Fast counter checkout (Alt + key shortcuts)</p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setShowShortcutsModal(false)}
                                    className="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg transition-colors"
                                    title="Close (Esc)"
                                >
                                    <FaTimes size={14} />
                                </button>
                            </div>

                            <div className="mt-4 space-y-4 max-h-[70vh] overflow-y-auto pr-1 text-xs">
                                {/* Navigation */}
                                <div>
                                    <div className="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Search & Focus</div>
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Focus Quick Product Search</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + P</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Focus Customer Selector</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + C</kbd>
                                        </div>
                                    </div>
                                </div>

                                {/* Items & Rows */}
                                <div>
                                    <div className="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Cart & Discount</div>
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Add Another Product Row</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + N</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Focus Overall Discount</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + D</kbd>
                                        </div>
                                    </div>
                                </div>

                                {/* Payments */}
                                <div>
                                    <div className="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Payment Status</div>
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Set Full Paid</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + 1</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Set Partial Paid (Focus Paid Amount)</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + 2</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Set Credit / Due</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + 3</kbd>
                                        </div>
                                    </div>
                                </div>

                                {/* Submission & Modal */}
                                <div>
                                    <div className="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Save & Help</div>
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-emerald-50/60 border border-emerald-100 transition-colors">
                                            <span className="text-emerald-900 font-bold">Complete & Save Invoice</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-emerald-200 rounded font-mono font-bold shadow-2xs text-emerald-800">Alt + S</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Open / Close Shortcuts Help</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Alt + H</kbd>
                                        </div>
                                        <div className="flex items-center justify-between p-2 rounded-lg bg-gray-50 hover:bg-indigo-50/50 transition-colors">
                                            <span className="text-gray-700 font-medium">Close Modal / Popover</span>
                                            <kbd className="px-2 py-0.5 bg-white border border-gray-300 rounded font-mono font-bold shadow-2xs">Esc</kbd>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="mt-5 pt-3 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                                <span>Tip: All shortcuts are Alt + key combinations.</span>
                                <button
                                    type="button"
                                    onClick={() => setShowShortcutsModal(false)}
                                    className="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-medium rounded-lg transition-colors shadow-2xs"
                                >
                                    Got it
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
