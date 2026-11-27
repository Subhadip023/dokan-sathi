import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import ApplicationLogo from '@/Components/ApplicationLogo';
import {
    FiShoppingCart,
    FiBookOpen,
    FiPackage,
    FiTag,
    FiTruck,
    FiPieChart,
    FiGlobe,
    FiUsers,
    FiCheck,
    FiX,
    FiChevronLeft,
    FiChevronRight,
    FiMaximize2,
    FiSmartphone,
    FiArrowRight,
} from 'react-icons/fi';

const IMG = (file) => `/images/demo-image/${file}`;

const FEATURES = [
    {
        icon: FiShoppingCart,
        eyebrow: 'Point of Sale',
        title: 'Bill customers in seconds',
        text: 'A fast billing counter built for busy shops. Search products, add packets or loose pieces, apply discounts and print the invoice without touching the mouse.',
        points: [
            'Keyboard shortcuts for every action (Alt + P, Alt + S…)',
            'Full paid, partial or credit payment in one click',
            'A4, A5 and 2-in-1 printable PDF invoices',
        ],
        image: '13_pos_billing_active.png',
        focus: '68% 35%',
        caption: 'POS billing counter',
    },
    {
        icon: FiBookOpen,
        eyebrow: 'Khata Book',
        title: 'Never lose track of who owes you',
        text: 'Every credit sale lands in the digital Khata. See outstanding dues per customer and record payments as they come in, partial or full.',
        points: [
            'Clear Paid / Partial / Credit status on every invoice',
            'Due invoices list with quick payment collection',
            'Running balance per customer',
        ],
        image: '11_sales_due_khata.png',
        focus: '55% 30%',
        caption: 'Due invoices & Khata',
    },
    {
        icon: FiPackage,
        eyebrow: 'Inventory',
        title: 'Know your stock before it runs out',
        text: 'Track stock by packets and pieces per packet, with cost rate and selling rate side by side. Low-stock badges warn you before a best-seller goes empty.',
        points: [
            'Packet + piece based stock counting',
            'Cost vs. selling rate for real margins',
            'Low-stock alerts and stock adjustments',
        ],
        image: '08_product_add_modal.png',
        focus: '50% 48%',
        caption: 'Add a product with packet size, cost & selling rate',
    },
    {
        icon: FiTag,
        eyebrow: 'Customer Groups',
        title: 'Different prices for different buyers',
        text: 'Group customers as Retail, Wholesale or VIP and give each group its own pricing rule. The POS applies the right price automatically when you pick the customer.',
        points: [
            'Percentage discounts or wholesale rates per group',
            'Applied automatically at checkout',
            'Override the rate on any line when needed',
        ],
        image: '38_pos_wholesale_pricing.png',
        focus: '62% 35%',
        caption: 'Group pricing applied in POS',
    },
    {
        icon: FiTruck,
        eyebrow: 'Suppliers & Orders',
        title: 'Restock without the paperwork',
        text: 'Keep every distributor in one place and raise purchase orders against them. When an order is marked Received, stock is added to your inventory automatically.',
        points: [
            'Supplier directory with contact details',
            'Multi-item purchase orders with live totals',
            'Auto stock credit on receiving',
        ],
        image: '19_purchase_order_create.png',
        focus: '55% 35%',
        caption: 'Create purchase order',
    },
    {
        icon: FiPieChart,
        eyebrow: 'Profit & Loss',
        title: 'See your real profit, not just sales',
        text: 'Dokan Sathi subtracts cost of goods and your running expenses (rent, electricity, salaries, packaging) from revenue to show the true net profit of your shop.',
        points: [
            'Gross margin and net profit report',
            'Overhead expense tracking',
            'Capital investment records',
        ],
        image: '28_reports_profit_and_loss.png',
        focus: '62% 33%',
        caption: 'Profit & Loss report',
    },
    {
        icon: FiGlobe,
        eyebrow: 'Online Price List',
        title: 'Share your price list on WhatsApp',
        text: 'Every shop gets its own public catalog link. Send it to buyers on WhatsApp or social media; they can browse your prices and download a PDF, no login needed.',
        points: [
            'Your own shop URL and logo',
            'One-tap PDF price list download',
            'Works great on phones',
        ],
        image: '05_public_store_catalog.png',
        focus: '50% 22%',
        caption: 'Public store catalog',
    },
    {
        icon: FiUsers,
        eyebrow: 'Staff & Compliance',
        title: 'Run the shop as a team',
        text: 'Give cashiers their own login with limited access while the owner keeps full control. Track trade licence, FSSAI, GST and drug licence expiry dates in one place.',
        points: [
            'Owner and cashier roles',
            'Licence expiry tracking',
            'Store branding and settings',
        ],
        image: '22_staff_management.png',
        focus: '60% 30%',
        caption: 'Staff management',
    },
];

const GALLERY = [
    {
        name: 'Sales & POS',
        items: [
            ['12_pos_billing_counter.png', 'POS billing terminal', 'Start a new invoice with keyboard-first product search.'],
            ['13_pos_billing_active.png', 'POS checkout', 'Discounts, paid amount and due balance calculated live.'],
            ['37_pos_customer_group_pricing.png', 'Customer group pricing', 'VIP / group discounts applied automatically on selection.'],
            ['38_pos_wholesale_pricing.png', 'Wholesale pricing', 'Wholesale buyers get their own rates at the counter.'],
            ['10_sales_history.png', 'Sales history', 'Every sale with its payment status: Paid, Partial or Credit.'],
            ['11_sales_due_khata.png', 'Due invoices (Khata)', 'Outstanding customer dues with quick payment collection.'],
        ],
    },
    {
        name: 'Products & Stock',
        items: [
            ['06_dashboard_overview.png', 'Dashboard', 'Low stock, product count, stock value and sales trend graph.'],
            ['07_products_catalog.png', 'Product inventory', 'Cost rate, selling rate, packet size and stock alerts.'],
            ['08_product_add_modal.png', 'Add product', 'Record a product with rates and reorder level.'],
            ['09_store_price_list.png', 'Internal price list', 'Searchable price list with PDF export.'],
        ],
    },
    {
        name: 'Customers & Suppliers',
        items: [
            ['14_customers_directory.png', 'Customer directory', 'Customers with contact info, purchases and dues.'],
            ['15_customer_add_modal.png', 'Add customer', 'Quick onboarding with shop name and phone.'],
            ['36_customer_groups_modal.png', 'Customer groups', 'Create Retail, Wholesale or VIP groups with pricing rules.'],
            ['16_suppliers_directory.png', 'Suppliers', 'Distributor and vendor registry.'],
            ['17_supplier_add_modal.png', 'Add supplier', 'Add a new distributor in seconds.'],
            ['18_purchase_orders_list.png', 'Purchase orders', 'Track orders as Pending, Ordered or Received.'],
            ['19_purchase_order_create.png', 'Create purchase order', 'Multi-item order with live total.'],
        ],
    },
    {
        name: 'Money & Reports',
        items: [
            ['28_reports_profit_and_loss.png', 'Profit & Loss', 'Revenue, COGS, expenses and net profit.'],
            ['20_overhead_expenses.png', 'Overhead expenses', 'Rent, electricity, packaging and other costs.'],
            ['21_overhead_expense_add_modal.png', 'Record expense', 'Log a daily expense quickly.'],
            ['26_store_investments.png', 'Investments', 'Capital, partner equity and equipment purchases.'],
            ['27_investment_add_modal.png', 'Record investment', 'Add a new capital entry.'],
        ],
    },
    {
        name: 'Store & Team',
        items: [
            ['22_staff_management.png', 'Staff', 'Owner and cashier accounts with role-based access.'],
            ['23_staff_add_modal.png', 'Add staff', 'Create a login for a cashier or assistant.'],
            ['24_compliance_licenses.png', 'Licences', 'FSSAI, trade licence, GST and drug licence expiry tracking.'],
            ['25_license_add_modal.png', 'Add licence', 'Register a business certificate or permit.'],
            ['29_dokan_store_settings.png', 'Store settings', 'Shop URL, logo, address and branding.'],
            ['30_user_account_profile.png', 'Profile', 'Account details and password.'],
        ],
    },
    {
        name: 'Public pages',
        items: [
            ['05_public_store_catalog.png', 'Public price catalog', 'What your customers see when you share your shop link.'],
            ['02_login_page.png', 'Sign in', 'Secure login for owners and staff.'],
            ['03_register_page.png', 'Register', 'Create your shop account in a minute.'],
        ],
    },
];

const MOBILE = [
    ['31_mobile_dashboard.png', 'Dashboard'],
    ['32_mobile_pos_billing.png', 'POS billing'],
    ['33_mobile_products_list.png', 'Products'],
    ['34_mobile_sales_list.png', 'Sales'],
    ['35_mobile_public_catalog.png', 'Public catalog'],
];

const STEPS = [
    ['Create your shop', 'Register, set your shop name, logo and public link.'],
    ['Add your products', 'Enter products with cost rate, selling rate and stock.'],
    ['Start billing', 'Sell from the POS, collect dues and watch your profit.'],
];

// On phones a full desktop screenshot shrinks to ~350px wide and becomes unreadable,
// so below `sm` we zoom into `focus` (the important part of the screen) instead.
function BrowserFrame({ src, alt, onClick, focus = '50% 30%', className = '' }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`group block w-full overflow-hidden rounded-xl border border-gray-200 bg-white text-left shadow-xl shadow-indigo-100/60 ring-1 ring-black/5 transition hover:-translate-y-0.5 hover:shadow-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 ${className}`}
        >
            <div className="flex items-center gap-1.5 border-b border-gray-100 bg-gray-50 px-3 py-2">
                <span className="h-2.5 w-2.5 rounded-full bg-red-300" />
                <span className="h-2.5 w-2.5 rounded-full bg-amber-300" />
                <span className="h-2.5 w-2.5 rounded-full bg-emerald-300" />
                <span className="ml-auto hidden items-center gap-1 text-[11px] font-medium text-gray-400 opacity-0 transition group-hover:opacity-100 sm:flex">
                    <FiMaximize2 className="h-3 w-3" /> Click to enlarge
                </span>
            </div>
            <div className="relative aspect-[4/3] overflow-hidden sm:aspect-auto">
                <img
                    src={src}
                    alt={alt}
                    loading="lazy"
                    style={{ objectPosition: focus, transformOrigin: focus }}
                    className="block h-full w-full scale-[1.7] object-cover sm:h-auto sm:scale-100"
                />
                <span className="absolute bottom-2 right-2 flex items-center gap-1 rounded-full bg-gray-900/75 px-2.5 py-1 text-[11px] font-medium text-white shadow sm:hidden">
                    <FiMaximize2 className="h-3 w-3" /> Tap to view full screen
                </span>
            </div>
        </button>
    );
}

function PhoneFrame({ src, alt, onClick }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="block w-full overflow-hidden rounded-[1.75rem] border-[6px] border-gray-900 bg-gray-900 shadow-xl transition hover:-translate-y-1 hover:shadow-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        >
            <img src={src} alt={alt} loading="lazy" className="block w-full rounded-[1.25rem]" />
        </button>
    );
}

function Lightbox({ items, index, onClose, onMove }) {
    const item = index !== null ? items[index] : null;

    useEffect(() => {
        if (!item) return;
        const onKey = (e) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'ArrowRight') onMove(1);
            if (e.key === 'ArrowLeft') onMove(-1);
        };
        document.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = '';
        };
    }, [item, onClose, onMove]);

    if (!item) return null;

    return (
        <div
            className="fixed inset-0 z-50 flex flex-col bg-gray-950/90 backdrop-blur-sm"
            onClick={onClose}
            role="dialog"
            aria-modal="true"
        >
            <div className="flex items-center justify-between px-4 py-3 text-white sm:px-6">
                <div>
                    <p className="text-sm font-semibold sm:text-base">{item.title}</p>
                    {item.text && <p className="text-xs text-gray-300 sm:text-sm">{item.text}</p>}
                </div>
                <div className="flex items-center gap-3">
                    <span className="text-xs text-gray-400">
                        {index + 1} / {items.length}
                    </span>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-full bg-white/10 p-2 hover:bg-white/20"
                        aria-label="Close"
                    >
                        <FiX className="h-5 w-5" />
                    </button>
                </div>
            </div>
            <div className="relative min-h-0 flex-1">
                <div className={`flex h-full items-center overflow-auto px-4 pb-20 sm:justify-center sm:px-16 sm:pb-6 ${item.tall ? 'justify-center' : ''}`}>
                    <img
                        src={item.src}
                        alt={item.title}
                        onClick={(e) => e.stopPropagation()}
                        className={`rounded-lg shadow-2xl ${
                            item.tall
                                ? 'max-h-full max-w-full object-contain'
                                : 'h-auto w-[230%] max-w-none sm:max-h-full sm:w-auto sm:max-w-full sm:object-contain'
                        }`}
                    />
                </div>
                {!item.tall && (
                    <p className="pointer-events-none absolute inset-x-0 bottom-16 text-center text-xs text-gray-300 sm:hidden">
                        Swipe sideways to see the whole screen
                    </p>
                )}
                {items.length > 1 && (
                    <>
                        <button
                            type="button"
                            onClick={(e) => {
                                e.stopPropagation();
                                onMove(-1);
                            }}
                            className="absolute bottom-3 left-4 rounded-full bg-white/15 p-3 text-white hover:bg-white/25 sm:bottom-auto sm:left-4 sm:top-1/2 sm:-translate-y-1/2"
                            aria-label="Previous"
                        >
                            <FiChevronLeft className="h-6 w-6" />
                        </button>
                        <button
                            type="button"
                            onClick={(e) => {
                                e.stopPropagation();
                                onMove(1);
                            }}
                            className="absolute bottom-3 right-4 rounded-full bg-white/15 p-3 text-white hover:bg-white/25 sm:bottom-auto sm:right-4 sm:top-1/2 sm:-translate-y-1/2"
                            aria-label="Next"
                        >
                            <FiChevronRight className="h-6 w-6" />
                        </button>
                    </>
                )}
            </div>
        </div>
    );
}

export default function Welcome({ auth }) {
    const [tab, setTab] = useState(0);
    const [lightbox, setLightbox] = useState({ items: [], index: null });

    const open = (items, index) => setLightbox({ items, index });
    const close = useCallback(() => setLightbox((l) => ({ ...l, index: null })), []);
    const move = useCallback(
        (dir) =>
            setLightbox((l) => ({
                ...l,
                index: (l.index + dir + l.items.length) % l.items.length,
            })),
        [],
    );

    const featureSlides = FEATURES.map((f) => ({ src: IMG(f.image), title: f.caption, text: f.title }));
    const gallerySlides = GALLERY[tab].items.map(([file, title, text]) => ({ src: IMG(file), title, text }));
    const mobileSlides = MOBILE.map(([file, title]) => ({ src: IMG(file), title: `Mobile · ${title}`, tall: true }));
    const heroSlides = [{ src: IMG('38_pos_wholesale_pricing.png'), title: 'POS billing', text: 'Record a sale with automatic group pricing' }];

    const primaryCta = auth.user ? (
        <Link
            href={route('dashboard')}
            className="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-lg shadow-indigo-200 transition hover:bg-indigo-700"
        >
            Go to Dashboard <FiArrowRight />
        </Link>
    ) : (
        <Link
            href={route('register')}
            className="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-6 py-3 text-base font-semibold text-white shadow-lg shadow-indigo-200 transition hover:bg-indigo-700"
        >
            Start for free <FiArrowRight />
        </Link>
    );

    return (
        <>
            <Head title="Dokan Sathi - Shop Billing, Stock & Khata Management" />

            <div className="min-h-screen bg-white text-gray-900 selection:bg-indigo-500 selection:text-white">
                {/* Nav */}
                <header className="sticky top-0 z-40 border-b border-gray-100 bg-white/85 backdrop-blur">
                    <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6">
                        <a href="#top" className="flex items-center gap-2.5">
                            <ApplicationLogo className="h-9 w-auto" />
                            <span className="text-xl font-bold tracking-tight">Dokan Sathi</span>
                        </a>
                        <nav className="hidden items-center gap-1 text-sm font-medium text-gray-600 md:flex">
                            <a href="#features" className="rounded-md px-3 py-2 hover:bg-gray-50 hover:text-indigo-600">Features</a>
                            <a href="#screens" className="rounded-md px-3 py-2 hover:bg-gray-50 hover:text-indigo-600">Screens</a>
                            <a href="#mobile" className="rounded-md px-3 py-2 hover:bg-gray-50 hover:text-indigo-600">Mobile</a>
                            <a href="#start" className="rounded-md px-3 py-2 hover:bg-gray-50 hover:text-indigo-600">Get started</a>
                        </nav>
                        <div className="flex items-center gap-2">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700"
                                >
                                    Dashboard
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="rounded-md px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href={route('register')}
                                        className="hidden rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 sm:inline-block"
                                    >
                                        Register
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </header>

                {/* Hero */}
                <section id="top" className="relative overflow-hidden bg-gradient-to-b from-indigo-50 via-white to-white">
                    <div className="pointer-events-none absolute -top-40 left-1/2 h-[500px] w-[900px] -translate-x-1/2 rounded-full bg-indigo-200/40 blur-3xl" />
                    <div className="relative mx-auto max-w-7xl px-4 pb-16 pt-14 sm:px-6 lg:pt-20">
                        <div className="mx-auto max-w-3xl text-center">
                            <span className="inline-flex items-center gap-2 rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-semibold text-indigo-700 shadow-sm">
                                দোকান সাথী · Billing · Stock · Khata · Profit
                            </span>
                            <h1 className="mt-6 text-4xl font-extrabold tracking-tight text-gray-900 sm:text-5xl lg:text-6xl">
                                Run your whole shop
                                <span className="block text-indigo-600">from one simple app</span>
                            </h1>
                            <p className="mx-auto mt-6 max-w-2xl text-lg text-gray-600">
                                Dokan Sathi replaces the paper khata and the calculator. Bill customers fast, track
                                every rupee of credit, know your stock and see your real profit, for retail and
                                wholesale shops alike.
                            </p>
                            <div className="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                                {primaryCta}
                                <a
                                    href="#screens"
                                    className="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-6 py-3 text-base font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50"
                                >
                                    See the app
                                </a>
                            </div>
                        </div>

                        <div className="mx-auto mt-14 max-w-5xl">
                            <BrowserFrame
                                src={heroSlides[0].src}
                                alt="Dokan Sathi POS billing screen"
                                focus="62% 35%"
                                onClick={() => open(heroSlides, 0)}
                            />
                        </div>

                        <dl className="mx-auto mt-12 grid max-w-4xl grid-cols-2 gap-4 sm:grid-cols-4">
                            {[
                                ['Keyboard-first', 'POS billing'],
                                ['Digital', 'Khata & dues'],
                                ['Real-time', 'Profit & loss'],
                                ['Owner + cashier', 'Staff roles'],
                            ].map(([value, label]) => (
                                <div key={label} className="rounded-xl border border-gray-100 bg-white p-4 text-center shadow-sm">
                                    <dt className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</dt>
                                    <dd className="mt-1 text-base font-bold text-indigo-600 sm:text-lg">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>

                {/* Features */}
                <section id="features" className="scroll-mt-16 py-16 sm:py-24">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <div className="mx-auto max-w-2xl text-center">
                            <p className="text-sm font-semibold uppercase tracking-wider text-indigo-600">What you can do</p>
                            <h2 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">
                                Everything a shop needs, nothing it doesn't
                            </h2>
                            <p className="mt-4 text-gray-600">
                                These are real screens from the app. Click any screenshot to see it full size.
                            </p>
                        </div>

                        <div className="mt-16 space-y-20 sm:space-y-28">
                            {FEATURES.map((f, i) => {
                                const Icon = f.icon;
                                const reverse = i % 2 === 1;
                                return (
                                    <div key={f.title} className="grid items-center gap-10 lg:grid-cols-12 lg:gap-14">
                                        <div className={`lg:col-span-5 ${reverse ? 'lg:order-2' : ''}`}>
                                            <div className="inline-flex items-center gap-2 rounded-lg bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-700">
                                                <Icon className="h-4 w-4" /> {f.eyebrow}
                                            </div>
                                            <h3 className="mt-4 text-2xl font-bold tracking-tight sm:text-3xl">{f.title}</h3>
                                            <p className="mt-4 text-gray-600">{f.text}</p>
                                            <ul className="mt-6 space-y-3">
                                                {f.points.map((p) => (
                                                    <li key={p} className="flex items-start gap-3 text-gray-700">
                                                        <span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                                                            <FiCheck className="h-3.5 w-3.5" />
                                                        </span>
                                                        {p}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                        <div className={`lg:col-span-7 ${reverse ? 'lg:order-1' : ''}`}>
                                            <BrowserFrame
                                                src={IMG(f.image)}
                                                alt={f.caption}
                                                focus={f.focus}
                                                onClick={() => open(featureSlides, i)}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </section>

                {/* Screen gallery */}
                <section id="screens" className="scroll-mt-16 bg-gray-50 py-16 sm:py-24">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <div className="mx-auto max-w-2xl text-center">
                            <p className="text-sm font-semibold uppercase tracking-wider text-indigo-600">Take the tour</p>
                            <h2 className="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Every screen in the app</h2>
                            <p className="mt-4 text-gray-600">
                                Pick a section to browse its screens. Use the arrow keys to flip through them in full size.
                            </p>
                        </div>

                        <div className="mt-10 flex gap-2 overflow-x-auto pb-2 sm:flex-wrap sm:justify-center">
                            {GALLERY.map((g, i) => (
                                <button
                                    key={g.name}
                                    type="button"
                                    onClick={() => setTab(i)}
                                    className={`shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition ${
                                        tab === i
                                            ? 'bg-indigo-600 text-white shadow-md shadow-indigo-200'
                                            : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:text-indigo-600'
                                    }`}
                                >
                                    {g.name}
                                    <span className={`ml-2 text-xs ${tab === i ? 'text-indigo-200' : 'text-gray-400'}`}>
                                        {g.items.length}
                                    </span>
                                </button>
                            ))}
                        </div>

                        <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            {GALLERY[tab].items.map(([file, title, text], i) => (
                                <button
                                    key={file}
                                    type="button"
                                    onClick={() => open(gallerySlides, i)}
                                    className="group overflow-hidden rounded-xl border border-gray-200 bg-white text-left shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                >
                                    <div className="aspect-[16/10] overflow-hidden border-b border-gray-100 bg-gray-100">
                                        <img
                                            src={IMG(file)}
                                            alt={title}
                                            loading="lazy"
                                            className="h-full w-full object-cover object-top transition duration-300 group-hover:scale-[1.03]"
                                        />
                                    </div>
                                    <div className="p-4">
                                        <p className="font-semibold text-gray-900">{title}</p>
                                        <p className="mt-1 text-sm text-gray-500">{text}</p>
                                    </div>
                                </button>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Mobile */}
                <section id="mobile" className="scroll-mt-16 py-16 sm:py-24">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6">
                        <div className="mx-auto max-w-2xl text-center">
                            <div className="inline-flex items-center gap-2 rounded-lg bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-700">
                                <FiSmartphone className="h-4 w-4" /> Works on any phone
                            </div>
                            <h2 className="mt-4 text-3xl font-bold tracking-tight sm:text-4xl">Your shop in your pocket</h2>
                            <p className="mt-4 text-gray-600">
                                No app to install. Open Dokan Sathi in your phone's browser to bill, check stock or see
                                today's sales from anywhere.
                            </p>
                        </div>
                        <div className="mt-12 grid grid-cols-2 gap-6 sm:grid-cols-3 lg:grid-cols-5">
                            {MOBILE.map(([file, title], i) => (
                                <div key={file} className={i === 4 ? 'col-span-2 mx-auto w-1/2 sm:col-span-1 sm:w-full' : ''}>
                                    <PhoneFrame src={IMG(file)} alt={`Mobile ${title}`} onClick={() => open(mobileSlides, i)} />
                                    <p className="mt-3 text-center text-sm font-medium text-gray-600">{title}</p>
                                </div>
                            ))}
                        </div>
                    </div>
                </section>

                {/* Get started */}
                <section id="start" className="scroll-mt-16 px-4 pb-20 sm:px-6">
                    <div className="mx-auto max-w-6xl overflow-hidden rounded-3xl bg-indigo-600 px-6 py-14 text-white shadow-2xl shadow-indigo-200 sm:px-12">
                        <div className="text-center">
                            <h2 className="text-3xl font-bold tracking-tight sm:text-4xl">Get your shop running in 3 steps</h2>
                            <p className="mx-auto mt-3 max-w-xl text-indigo-100">
                                Set up takes a few minutes. Your first bill can go out today.
                            </p>
                        </div>
                        <ol className="mt-10 grid gap-6 sm:grid-cols-3">
                            {STEPS.map(([title, text], i) => (
                                <li key={title} className="rounded-2xl bg-white/10 p-6 ring-1 ring-white/15">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white text-sm font-bold text-indigo-600">
                                        {i + 1}
                                    </span>
                                    <p className="mt-4 text-lg font-semibold">{title}</p>
                                    <p className="mt-1 text-sm text-indigo-100">{text}</p>
                                </li>
                            ))}
                        </ol>
                        <div className="mt-10 flex flex-col justify-center gap-3 sm:flex-row">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="inline-flex items-center justify-center gap-2 rounded-lg bg-white px-6 py-3 font-semibold text-indigo-700 shadow hover:bg-indigo-50"
                                >
                                    Go to Dashboard <FiArrowRight />
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('register')}
                                        className="inline-flex items-center justify-center gap-2 rounded-lg bg-white px-6 py-3 font-semibold text-indigo-700 shadow hover:bg-indigo-50"
                                    >
                                        Create your shop <FiArrowRight />
                                    </Link>
                                    <Link
                                        href={route('login')}
                                        className="inline-flex items-center justify-center rounded-lg px-6 py-3 font-semibold text-white ring-1 ring-white/40 hover:bg-white/10"
                                    >
                                        I already have an account
                                    </Link>
                                </>
                            )}
                        </div>
                    </div>
                </section>

                <footer className="border-t border-gray-100 py-8">
                    <div className="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-4 text-sm text-gray-500 sm:flex-row sm:px-6">
                        <div className="flex items-center gap-2">
                            <ApplicationLogo className="h-6 w-auto" />
                            <span className="font-semibold text-gray-700">Dokan Sathi</span>
                            <span>(দোকান সাথী)</span>
                        </div>
                        <p>&copy; {new Date().getFullYear()} Dokan Sathi. All rights reserved.</p>
                    </div>
                </footer>
            </div>

            <Lightbox items={lightbox.items} index={lightbox.index} onClose={close} onMove={move} />
        </>
    );
}
