import ApplicationLogo from '@/Components/ApplicationLogo';
import Dropdown from '@/Components/Dropdown';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Toaster } from 'react-hot-toast';
import {
    FaTachometerAlt,
    FaBoxes,
    FaTags,
    FaUsers,
    FaTruck,
    FaClipboardList,
    FaClipboardCheck,
    FaShoppingCart,
    FaFileInvoiceDollar,
    FaReceipt,
    FaChartLine,
    FaStore,
    FaUserTie,
    FaUserCircle,
    FaSignOutAlt,
    FaBars,
    FaTimes,
    FaChevronRight,
    FaChevronDown,
    FaHandHoldingUsd,
    FaIdCard,
    FaRecycle, FaMoneyBillWave, FaWallet } from 'react-icons/fa';

const SIDEBAR_STORAGE_KEY = 'dokan-sathi.sidebar-sections';

export default function AuthenticatedLayout({ header, children }) {
    const user = usePage().props.auth.user;
    const current_dokan = usePage().props.auth.current_dokan;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const isOwner = (user?.role ?? 1) === 1;

    // Sidebar sections. Dashboard stays on top; everything else is grouped so the list is short.
    // A section opens automatically when it holds the current page; other open/closed choices
    // are remembered per browser.
    const navSections = [
        {
            key: 'sell',
            name: 'Sales',
            icon: FaShoppingCart,
            items: [
                { name: 'Sales (POS)', href: route('sales.index'), active: route().current('sales.index') || route().current('sales.create'), icon: FaShoppingCart },
                { name: 'Due Invoices', href: route('sales.due'), active: route().current('sales.due'), icon: FaFileInvoiceDollar },
                { name: 'Customer Orders', href: route('customer-orders.index'), active: route().current('customer-orders.*'), icon: FaClipboardCheck },
                { name: 'Customers', href: route('coustomers.index'), active: route().current('coustomers.*'), icon: FaUsers },
            ],
        },
        {
            key: 'stock',
            name: 'Stock',
            icon: FaBoxes,
            items: [
                { name: 'Products', href: route('products.index'), active: route().current('products.index'), icon: FaBoxes },
                { name: 'Price List', href: route('products.price-list'), active: route().current('products.price-list'), icon: FaTags },
                { name: 'Damaged & Shop Use', href: route('stock-adjustments.index'), active: route().current('stock-adjustments.*'), icon: FaRecycle },
            ],
        },
        {
            key: 'purchase',
            name: 'Purchasing',
            icon: FaTruck,
            items: [
                { name: 'Supplier Orders', href: route('orders.index'), active: route().current('orders.*'), icon: FaClipboardList },
                { name: 'Suppliers', href: route('suppliers.index'), active: route().current('suppliers.*'), icon: FaTruck },
            ],
        },
        {
            key: 'money',
            name: 'Finance',
            icon: FaChartLine,
            items: [
                { name: 'Overhead Costs', href: route('overhead-costs.index'), active: route().current('overhead-costs.*'), icon: FaReceipt },
                { name: 'Investments', href: route('investments.index'), active: route().current('investments.*'), icon: FaHandHoldingUsd, ownerOnly: true },
                { name: 'P&L Report', href: route('reports.pnl'), active: route().current('reports.pnl'), icon: FaChartLine, ownerOnly: true },
                { name: 'Salary & Commission', href: route('staff.pay'), active: route().current('staff.pay'), icon: FaMoneyBillWave, ownerOnly: true },
            ],
        },
        {
            key: 'settings',
            name: 'Settings',
            icon: FaStore,
            items: [
                { name: 'Store Settings', href: route('dokan.edit'), active: route().current('dokan.edit'), icon: FaStore, ownerOnly: true },
                { name: 'Staff', href: route('staff.index'), active: route().current('staff.*') && !route().current('staff.pay'), icon: FaUserTie, ownerOnly: true },
                { name: 'MyMoney', href: route('my-money.show'), active: route().current('my-money.*'), icon: FaWallet, ownerOnly: true },
                { name: 'Licenses', href: route('licenses.index'), active: route().current('licenses.*'), icon: FaIdCard, ownerOnly: true },
            ],
        },
    ]
        .map((section) => ({ ...section, items: section.items.filter((item) => !item.ownerOnly || isOwner) }))
        .filter((section) => section.items.length > 0);

    const dashboardItem = { name: 'Dashboard', href: route('dashboard'), active: route().current('dashboard'), icon: FaTachometerAlt };

    const [openSections, setOpenSections] = useState(() => {
        let saved = {};
        try {
            saved = JSON.parse(window.localStorage.getItem(SIDEBAR_STORAGE_KEY) || '{}') || {};
        } catch {
            saved = {};
        }
        // First visit: open Sales (daily work). The current page's section is always opened below.
        return { sell: true, ...saved };
    });

    const toggleSection = (key) => {
        setOpenSections((prev) => {
            const next = { ...prev, [key]: !prev[key] };
            try {
                window.localStorage.setItem(SIDEBAR_STORAGE_KEY, JSON.stringify(next));
            } catch {
                // Storage blocked (private mode): the sidebar still works, it just won't remember.
            }
            return next;
        });
    };

    const renderNavLink = (item, nested = false) => {
        const Icon = item.icon;
        return (
            <Link
                key={item.name}
                href={item.href}
                onClick={() => setSidebarOpen(false)}
                aria-current={item.active ? 'page' : undefined}
                className={`group flex items-center justify-between rounded-lg text-sm font-medium transition-all duration-150 ${
                    nested ? 'py-2 pl-9 pr-3' : 'px-3.5 py-2.5'
                } ${
                    item.active
                        ? 'bg-indigo-50 text-indigo-700 font-bold border-l-4 border-indigo-600 shadow-2xs'
                        : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'
                }`}
            >
                <div className="flex items-center space-x-3">
                    <Icon
                        className={`h-4 w-4 shrink-0 transition-colors ${
                            item.active ? 'text-indigo-600' : 'text-gray-400 group-hover:text-indigo-600'
                        }`}
                    />
                    <span>{item.name}</span>
                </div>
                {item.active && <FaChevronRight size={10} className="text-indigo-600" />}
            </Link>
        );
    };

    return (
        <div className="min-h-screen md:h-screen md:overflow-hidden bg-gray-100 flex flex-col md:flex-row">
            <Toaster position="top-right" reverseOrder={false} />

            {/* Mobile Top Navbar Header */}
            <div className="md:hidden h-16 bg-white text-gray-900 flex items-center justify-between px-4 border-b border-gray-200 sticky top-0 z-30">
                <div className="flex items-center space-x-2">
                    <Link href="/">
                        <ApplicationLogo className="block h-8 w-auto fill-current text-indigo-600" />
                    </Link>
                    <span className="font-bold text-base text-gray-900 truncate max-w-[200px]">
                        {current_dokan?.name || 'Dokan Sathi'}
                    </span>
                </div>
                <button
                    type="button"
                    onClick={() => setSidebarOpen(true)}
                    className="p-2 rounded-md text-gray-500 hover:text-gray-700 hover:bg-gray-100 focus:outline-none"
                    aria-label="Open sidebar"
                >
                    <FaBars size={20} />
                </button>
            </div>

            {/* Mobile Overlay Backdrop */}
            {sidebarOpen && (
                <div
                    className="fixed inset-0 bg-gray-900/40 backdrop-blur-xs z-40 md:hidden"
                    onClick={() => setSidebarOpen(false)}
                />
            )}

            {/* Sidebar Navigation */}
            <aside
                className={`fixed md:sticky top-0 inset-y-0 left-0 z-50 w-64 bg-white text-gray-700 flex flex-col justify-between transition-transform duration-300 ease-in-out h-screen border-r border-gray-200 shadow-sm shrink-0 ${
                    sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'
                }`}
            >
                {/* Sidebar Header & Navigation */}
                <div className="flex flex-col flex-1 min-h-0">
                    <div className="h-16 px-5 border-b border-gray-200 flex items-center justify-between shrink-0">
                        <Link href="/" className="flex items-center space-x-3 group">
                            <ApplicationLogo className="block h-8 w-auto fill-current text-indigo-600 group-hover:scale-105 transition-transform" />
                            <div className="flex flex-col justify-center">
                                <span className="font-extrabold text-gray-900 text-base tracking-tight leading-tight">
                                    Dokan Sathi
                                </span>
                                <span className="text-[11px] text-indigo-600 font-bold truncate max-w-[140px] leading-tight">
                                    {current_dokan?.name || 'Store POS'}
                                </span>
                            </div>
                        </Link>
                        <button
                            type="button"
                            onClick={() => setSidebarOpen(false)}
                            className="md:hidden text-gray-400 hover:text-gray-600 p-1"
                        >
                            <FaTimes size={18} />
                        </button>
                    </div>

                    {/* Store Title Badge */}
                    {current_dokan && (
                        <div className="mx-4 mt-3 p-2.5 rounded-lg bg-indigo-50/60 border border-indigo-100 flex items-center space-x-2 text-xs shrink-0">
                            <span className="relative flex h-2 w-2">
                                <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span className="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                            </span>
                            <span className="font-semibold text-gray-700 truncate">
                                Store: <strong className="text-indigo-900">{current_dokan.name}</strong>
                            </span>
                        </div>
                    )}

                    {/* Navigation: Dashboard, then collapsible sections */}
                    <nav className="mt-3 px-3 overflow-y-auto flex-1 pb-4" aria-label="Main">
                        {renderNavLink(dashboardItem)}

                        <div className="mt-2 space-y-1">
                            {navSections.map((section) => {
                                const SectionIcon = section.icon;
                                const hasActive = section.items.some((item) => item.active);
                                const isOpen = hasActive || Boolean(openSections[section.key]);
                                const panelId = `nav-section-${section.key}`;
                                return (
                                    <div key={section.key}>
                                        <button
                                            type="button"
                                            onClick={() => toggleSection(section.key)}
                                            aria-expanded={isOpen}
                                            aria-controls={panelId}
                                            disabled={hasActive}
                                            title={hasActive ? 'Contains the current page' : undefined}
                                            className={`flex w-full items-center justify-between rounded-lg px-3.5 py-2 text-xs font-bold uppercase tracking-wider transition-colors ${
                                                hasActive ? 'text-indigo-700 cursor-default' : 'text-gray-500 hover:bg-gray-50 hover:text-gray-800'
                                            }`}
                                        >
                                            <span className="flex items-center space-x-3">
                                                <SectionIcon className={`h-4 w-4 ${hasActive ? 'text-indigo-600' : 'text-gray-400'}`} />
                                                <span>{section.name}</span>
                                            </span>
                                            <FaChevronDown
                                                size={10}
                                                className={`transition-transform duration-150 ${isOpen ? 'rotate-0' : '-rotate-90'} ${hasActive ? 'opacity-0' : ''}`}
                                            />
                                        </button>
                                        {isOpen && (
                                            <div id={panelId} className="mt-0.5 space-y-0.5">
                                                {section.items.map((item) => renderNavLink(item, true))}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </nav>
                </div>

                {/* Sidebar Bottom Profile Footer */}
                <div className="p-4 border-t border-gray-200 bg-gray-50/80 shrink-0">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center space-x-3 truncate mr-2">
                            <div className="h-9 w-9 rounded-full bg-indigo-100 border border-indigo-200 text-indigo-700 flex items-center justify-center font-bold text-sm">
                                {user.name.charAt(0).toUpperCase()}
                            </div>
                            <div className="truncate">
                                <span className="font-bold text-xs text-gray-900 block truncate">{user.name}</span>
                                <span className="text-[11px] text-gray-500 block truncate">{user.email}</span>
                            </div>
                        </div>

                        <div className="flex items-center space-x-1">
                            <Link
                                href={route('profile.edit')}
                                className="p-2 rounded-md text-gray-500 hover:text-indigo-600 hover:bg-gray-200/60 transition-colors"
                                title="Edit Profile"
                            >
                                <FaUserCircle size={16} />
                            </Link>
                            <Link
                                href={route('logout')}
                                method="post"
                                as="button"
                                className="p-2 rounded-md text-red-500 hover:text-red-700 hover:bg-red-50 transition-colors"
                                title="Log Out"
                            >
                                <FaSignOutAlt size={16} />
                            </Link>
                        </div>
                    </div>
                </div>
            </aside>

            {/* Main Content Body */}
            <div className="flex-1 flex flex-col min-w-0 h-full overflow-hidden">
                {/* Desktop Top Header Bar */}
                <header className="hidden md:flex h-16 bg-white border-b border-gray-200 px-6 items-center justify-between shrink-0 sticky top-0 z-30">
                    <div>
                        {header ? (
                            <h1 className="text-xl md:text-2xl font-bold text-gray-900 tracking-tight leading-none">
                                {header}
                            </h1>
                        ) : (
                            <h1 className="text-xl md:text-2xl font-bold text-gray-900 tracking-tight leading-none">
                                {current_dokan?.name || 'Dashboard'}
                            </h1>
                        )}
                    </div>

                    <div className="flex items-center space-x-4">
                        <div className="text-right">
                            <span className="text-[10px] text-gray-400 block uppercase font-bold leading-tight">Store Active</span>
                            <span className="text-xs font-bold text-gray-800 leading-tight">{current_dokan?.name || 'Store'}</span>
                        </div>
                        <Dropdown>
                            <Dropdown.Trigger>
                                <button
                                    type="button"
                                    className="inline-flex items-center rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs font-bold text-gray-700 hover:bg-gray-100 transition-colors"
                                >
                                    <div className="h-6 w-6 rounded-full bg-indigo-600 text-white flex items-center justify-center font-bold text-xs mr-2">
                                        {user.name.charAt(0).toUpperCase()}
                                    </div>
                                    {user.name}
                                </button>
                            </Dropdown.Trigger>
                            <Dropdown.Content>
                                <Dropdown.Link href={route('profile.edit')}>
                                    Profile Settings
                                </Dropdown.Link>
                                <Dropdown.Link href={route('logout')} method="post" as="button">
                                    Log Out
                                </Dropdown.Link>
                            </Dropdown.Content>
                        </Dropdown>
                    </div>
                </header>

                {/* Page Content Container */}
                <main className="flex-1 overflow-y-auto p-4 sm:p-6 md:p-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
