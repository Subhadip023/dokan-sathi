import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'react-hot-toast';
import PrimaryButton from '@/Components/PrimaryButton';
import Modal from '@/Components/Modal';
import { useState, useCallback } from 'react';
import Input from '@/Components/Input';
import { useForm, usePage } from '@inertiajs/react';
import SecondaryButton from '@/Components/SecondaryButton';
import { FaRegEdit, FaRecycle, FaExclamationTriangle, FaStore, FaCalendarAlt, FaArrowDown, FaArrowUp } from "react-icons/fa";
import { MdDeleteOutline } from "react-icons/md";
import QuantityTicker from '@/Components/QuantityTicker';
import Pagination from '@/Components/Pagination';
import debounce from 'lodash/debounce';
import ProductImagesInput from '@/Components/ProductImagesInput';
import ProductGallery, { ProductThumb } from '@/Components/ProductGallery';
export default function Dashboard({ products, packetSizes = [], summary, filters }) {
    const current_dokan = usePage().props.auth.current_dokan;
    const user = usePage().props.auth.user;
    const isOwner = (user?.role ?? 1) === 1;

    const [showModal, setShowModal] = useState(false);
    const [search, setSearch] = useState(filters.search || '');
    const [packetSizeFilter, setPacketSizeFilter] = useState(filters.packet_size || '');
    const [isEdit, setIdEdit] = useState(false);
    const [existingImages, setExistingImages] = useState([]);
    const [galleryProduct, setGalleryProduct] = useState(null);
    const { data, setData, post, errors, processing, transform, delete: deleteProduct } = useForm({
        dokan_id: current_dokan?.id,
        name: '',
        description: '',
        purchased_packets: 1,
        packet_size: 1,
        cost_rate: '',
        selling_rate: '',
        reorder_level: 5,
        images: [],
        remove_image_ids: [],
        cover_image_id: null,
    });
    const imageError = Object.entries(errors).find(([key]) => key === 'images' || key.startsWith('images.'))?.[1];

    const performSearch = useCallback(
        debounce((query, pSize) => {
            router.get(
                route('products.index'),
                { search: query, packet_size: pSize },
                { preserveState: true, replace: true }
            );
        }, 500),
        []
    );

    const handleSearchChange = (e) => {
        const value = e.target.value;
        setSearch(value);
        performSearch(value, packetSizeFilter);
    };

    const handlePacketSizeChange = (e) => {
        const pSize = e.target.value;
        setPacketSizeFilter(pSize);
        router.get(
            route('products.index'),
            { search: search, packet_size: pSize },
            { preserveState: true, replace: true }
        );
    };

    const resetForm = () => {
        setData({
            dokan_id: current_dokan?.id,
            name: '',
            description: '',
            purchased_packets: 1,
            packet_size: 1,
            cost_rate: '',
            selling_rate: '',
            reorder_level: 5,
            images: [],
            remove_image_ids: [],
            cover_image_id: null,
        });
        setExistingImages([]);
    };

    const saveForm = (e) => {
        e.preventDefault();
        const options = {
            onSuccess: () => {
                toast.success(isEdit ? 'Product updated successfully' : 'Product added successfully');
                setShowModal(false);
                resetForm();
            },
            onError: (error) => {
                console.log(error);
                toast.error(isEdit ? 'Failed to update product' : 'Failed to add product');
            }
        };
        // Files need multipart, and PHP only parses multipart on POST, so updates are
        // sent as POST with Laravel's _method=PUT spoofing.
        if (isEdit) {
            transform((d) => ({ ...d, _method: 'put' }));
            post(route('products.update', data.id), { ...options, forceFormData: true });
            return;
        }
        transform((d) => d);
        post(route('products.store'), { ...options, forceFormData: true });
    };

    const editProduct = (product) => {
        setIdEdit(true);

        setData({
            dokan_id: current_dokan?.id,
            id: product.id,
            name: product.name,
            description: product.description || '',
            purchased_packets: product.purchased_packets ?? '',
            packet_size: product.packet_size ?? 1,
            cost_rate: product.cost_rate ?? '',
            selling_rate: product.selling_rate ?? '',
            reorder_level: product.reorder_level ?? 5,
            images: [],
            remove_image_ids: [],
            cover_image_id: null,
        });
        setExistingImages(product.images || []);
        setShowModal(true);
    };

    const deleteProductfunc = (id) => {
        if (!confirm('Are you sure you want to delete this product?')) {
            return;
        }
        deleteProduct(route('products.destroy', id), {
            onSuccess: () => {
                toast.success('Product deleted successfully');
            },
            onError: () => {
                toast.error('Failed to delete product');
            }
        })

    };

    const [showAdjustModal, setShowAdjustModal] = useState(false);
    const [targetProduct, setTargetProduct] = useState(null);
    const {
        data: adjustData,
        setData: setAdjustData,
        post: postAdjust,
        processing: adjustProcessing,
        errors: adjustErrors,
        reset: resetAdjust,
    } = useForm({
        product_id: '',
        type: 'damage',
        quantity: 1,
        adjustment_date: new Date().toISOString().split('T')[0],
        note: '',
        create_overhead_expense: true,
    });

    const openAdjustModal = (product) => {
        setTargetProduct(product);
        setAdjustData({
            product_id: product.id,
            type: 'damage',
            quantity: 1,
            adjustment_date: new Date().toISOString().split('T')[0],
            note: '',
            create_overhead_expense: true,
        });
        setShowAdjustModal(true);
    };

    const handleAdjustSubmit = (e) => {
        e.preventDefault();
        postAdjust(route('stock-adjustments.store'), {
            onSuccess: () => {
                toast.success('Stock note logged and inventory updated');
                setShowAdjustModal(false);
                resetAdjust();
            },
            onError: () => {
                toast.error('Failed to log stock note');
            }
        });
    };
    return (
        <AuthenticatedLayout
            header={`Products`}
        >
            <Head title="Products" />
            <ProductGallery product={galleryProduct} onClose={() => setGalleryProduct(null)} />
            <Modal show={showModal} onClose={() => setShowModal(false)}>
                <div className="p-6 text-gray-900">
                    <h2 className="text-lg font-medium text-gray-900">
                        {isEdit ? `Edit Product` : `Add Product`}
                    </h2>
                    <form className="mt-4 flex flex-wrap justify-between items-center gap-y-4" onSubmit={saveForm}>
                        <Input
                            label="Name"
                            name="name"
                            id="name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            error={errors.name}
                            addClass={'w-full'}
                        />

                        <Input
                            label="Purchased Packets"
                            name="purchased_packets"
                            id="purchased_packets"
                            type="number"
                            value={data.purchased_packets}
                            onChange={(e) => setData('purchased_packets', e.target.value)}
                            error={errors.purchased_packets}
                            addClass={'w-full md:w-1/2 md:pr-2'}
                        />

                        <Input
                            label="Packet Size"
                            name="packet_size"
                            id="packet_size"
                            type="number"
                            value={data.packet_size}
                            onChange={(e) => setData('packet_size', e.target.value)}
                            error={errors.packet_size}
                            addClass={'w-full md:w-1/2 md:pl-2'}
                        />

                        {isOwner && (
                            <Input
                                label="Cost Rate (₹)"
                                name="cost_rate"
                                id="cost_rate"
                                type="number"
                                step="0.01"
                                value={data.cost_rate}
                                onChange={(e) => setData('cost_rate', e.target.value)}
                                error={errors.cost_rate}
                                addClass={'w-full md:w-1/3 md:pr-2'}
                            />
                        )}

                        <Input
                            label="Selling Rate (₹)"
                            name="selling_rate"
                            id="selling_rate"
                            type="number"
                            step="0.01"
                            value={data.selling_rate}
                            onChange={(e) => setData('selling_rate', e.target.value)}
                            error={errors.selling_rate}
                            addClass={`w-full ${isOwner ? 'md:w-1/3 md:px-2' : 'md:w-1/2 md:pr-2'}`}
                        />

                        <Input
                            label="Reorder Level"
                            name="reorder_level"
                            id="reorder_level"
                            type="number"
                            value={data.reorder_level}
                            onChange={(e) => setData('reorder_level', e.target.value)}
                            error={errors.reorder_level}
                            addClass={`w-full ${isOwner ? 'md:w-1/3 md:pl-2' : 'md:w-1/2 md:pl-2'}`}
                        />

                        <ProductImagesInput
                            existing={existingImages}
                            files={data.images}
                            removeIds={data.remove_image_ids}
                            coverId={data.cover_image_id}
                            error={imageError}
                            onChange={({ files, removeIds, coverId }) =>
                                setData((d) => ({ ...d, images: files, remove_image_ids: removeIds, cover_image_id: coverId }))
                            }
                        />

                        <div className="w-full">
                            <label htmlFor="description" className="block text-sm font-medium text-gray-700">
                                Description
                            </label>
                            <textarea
                                id="description"
                                name="description"
                                rows={3}
                                className="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                            />
                        </div>

                        <div className="w-full mb-4 items-end flex justify-end">
                            <SecondaryButton className='mr-3' onClick={() => {
                                setShowModal(false);
                                resetForm();
                            }}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={processing}>{processing ? 'Saving…' : 'Save'}</PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
            <div className="mx-auto w-full sm:px-6 lg:px-8">
                <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div className="p-4 md:p-6 text-gray-900">
                        <div className="mx-auto w-full">
                            <div>
                                <div className="p-0 md:p-6 text-gray-900">

                                    <div className="mt-4">
                                        <h2 className="text-2xl md:text-3xl font-serif text-gray-900 mb-4 md:m-5 font-bold">
                                            Product List
                                        </h2>
                                        <div className='flex flex-col md:flex-row items-center justify-between mb-4 md:mb-2 mx-0 md:mx-5 gap-4'>
                                            <div className="flex flex-col md:flex-row items-center gap-3 w-full md:w-2/3">
                                                <Input
                                                    placeholder='Search product name or description...'
                                                    value={search}
                                                    onChange={handleSearchChange}
                                                    addClass={'w-full md:w-1/2'}
                                                />
                                                <select
                                                    value={packetSizeFilter}
                                                    onChange={handlePacketSizeChange}
                                                    className="w-full md:w-auto border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-xs text-sm py-2 px-3 bg-white text-gray-700 font-medium"
                                                >
                                                    <option value="">All Packet Sizes</option>
                                                    {packetSizes.map((size) => (
                                                        <option key={size} value={size}>
                                                            Packet Size: {size} pcs
                                                        </option>
                                                    ))}
                                                </select>
                                                {packetSizeFilter && (
                                                    <button
                                                        onClick={() => handlePacketSizeChange({ target: { value: '' } })}
                                                        className="text-xs text-red-600 hover:text-red-800 font-medium underline"
                                                    >
                                                        Clear Filter
                                                    </button>
                                                )}
                                            </div>
                                            <div className="flex flex-col sm:flex-row items-center gap-2 w-full md:w-auto">
                                                <Link
                                                    href={route('stock-adjustments.index')}
                                                    className="w-full sm:w-auto inline-flex items-center justify-center px-3.5 py-2.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-sm font-semibold transition-all shrink-0 shadow-2xs"
                                                >
                                                    <FaRecycle className="mr-1.5" size={14} /> Damaged & Shop Use
                                                </Link>
                                                <PrimaryButton onClick={() => { resetForm(); setShowModal(true); setIdEdit(false); }} className='w-full sm:w-auto flex items-center justify-center shrink-0'>
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" strokeWidth={1.5} stroke="currentColor" className="w-6 h-6 mr-1">
                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                                    </svg>
                                                    Add Product
                                                </PrimaryButton>
                                            </div>
                                        </div>
                                    </div>
                                    <section className="text-gray-600 body-font">
                                        <div className="container py-5 mx-auto">
                                            
                                            {/* Mobile View (Cards) */}
                                            <div className="block md:hidden space-y-4">
                                                {products.data.map((product, index) => (
                                                    <div key={product.id} className={`p-4 rounded-lg border shadow-sm ${product.purchased_packets <= product.reorder_level ? 'bg-red-50 border-red-200 text-red-600' : 'bg-white border-gray-200'}`}>
                                                        <div className="flex justify-between items-start mb-3 gap-3">
                                                            <ProductThumb product={product} size="h-14 w-14" onClick={() => setGalleryProduct(product)} />
                                                            <div className="min-w-0 flex-1">
                                                                <span className="text-xs font-semibold text-gray-500 block mb-1">#{index + 1}</span>
                                                                <span className="font-bold text-gray-900 text-lg block">{product.name}</span>
                                                                {product.description && (
                                                                    <span className="text-xs text-gray-500 italic block mt-0.5">{product.description}</span>
                                                                )}
                                                            </div>
                                                            <div className="text-right text-sm shrink-0 pl-2">
                                                                <span className="text-emerald-700 font-bold block text-xs">Selling: ₹{product.selling_rate}</span>
                                                                {isOwner && product.cost_rate !== undefined && product.cost_rate !== null && (
                                                                    <span className="text-gray-500 block text-xs">Cost: ₹{product.cost_rate}</span>
                                                                )}
                                                            </div>
                                                        </div>
                                                        
                                                        <div className="flex justify-between items-center mb-3">
                                                            <div className="flex flex-col">
                                                                <span className="text-xs text-gray-500">Packets</span>
                                                                <QuantityTicker product={product} />
                                                            </div>
                                                            <div className="flex flex-col items-end text-xs">
                                                                <span className="text-gray-500">Packet Size: <strong>{product.packet_size}</strong></span>
                                                                <span className="text-gray-500">Reorder: <strong>{product.reorder_level}</strong></span>
                                                            </div>
                                                        </div>

                                                        <div className="flex justify-end gap-x-4 pt-3 border-t border-gray-100">
                                                            <button
                                                                onClick={() => openAdjustModal(product)}
                                                                className='text-rose-600 hover:text-rose-800 transition-colors'
                                                                title="Log Damaged / Shop Use / Reused Note"
                                                            >
                                                                <FaRecycle size={20} />
                                                            </button>
                                                            <button onClick={() => editProduct(product)} className='text-blue-600 hover:text-blue-800 transition-colors'>
                                                                <FaRegEdit size={20} />
                                                            </button>
                                                            <button onClick={() => deleteProductfunc(product.id)} className='text-red-600 hover:text-red-800 transition-colors'>
                                                                <MdDeleteOutline size={20} />
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>

                                            {/* Desktop View (Table) */}
                                            <div className="hidden md:block overflow-x-auto">
                                                <table className="table-auto w-full text-left whitespace-nowrap min-w-max border rounded-lg overflow-hidden">
                                                    <thead>
                                                        <tr>
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">#</th>
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Name & Description</th>
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Purchased Packets</th>
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Packet Size</th>
                                                            {isOwner && <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Cost Rate</th>}
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Selling Rate</th>
                                                            <th className="px-4 py-3 title-font tracking-wider font-medium text-gray-900 text-sm bg-gray-100">Reorder Level</th>
                                                            <th className="px-4 py-3 title-font text-center font-medium text-gray-900 text-sm bg-gray-100">Actions</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {products.data.map((product, index) => (
                                                            <tr key={product.id} className={`border-b bg-white hover:bg-gray-50 ${product.purchased_packets <= product.reorder_level ? 'bg-red-50 text-red-600' : ''}`}>
                                                                <td className="px-4 py-3">{index + 1}</td>
                                                                <td className="px-4 py-3">
                                                                    <div className="flex items-center gap-3">
                                                                        <ProductThumb product={product} size="h-11 w-11" onClick={() => setGalleryProduct(product)} />
                                                                        <div className="min-w-0">
                                                                            <span className="font-semibold text-gray-900 block">{product.name}</span>
                                                                            {product.description && (
                                                                                <span className="text-xs text-gray-500 italic block mt-0.5 max-w-xs truncate" title={product.description}>
                                                                                    {product.description}
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                </td>
                                                                <td className="px-4 py-3">
                                                                    <QuantityTicker product={product} />
                                                                </td>
                                                                <td className="px-4 py-3">{product.packet_size}</td>
                                                                {isOwner && <td className="px-4 py-3">₹{product.cost_rate}</td>}
                                                                <td className="px-4 py-3 font-bold text-emerald-700">₹{product.selling_rate}</td>
                                                                <td className="px-4 py-3">{product.reorder_level}</td>
                                                                <td className="px-4 py-3 flex items-center justify-center gap-x-2">
                                                                    <button
                                                                        onClick={() => openAdjustModal(product)}
                                                                        title="Log Damaged / Shop Use / Reused Note"
                                                                        className='mr-1 text-rose-600 hover:text-rose-800 hover:scale-110 transition-all duration-200 ease-in-out'
                                                                    >
                                                                        <FaRecycle size={18} />
                                                                    </button>

                                                                    <button onClick={() => editProduct(product)} className='mr-2 text-blue-600 hover:scale-110 transition-all duration-200 ease-in-out'>
                                                                        <FaRegEdit size={18} />
                                                                    </button>

                                                                    <button onClick={() => deleteProductfunc(product.id)} className='text-red-600 hover:text-red-800 hover:scale-105 transition-all duration-200 ease-in-out'>
                                                                        <MdDeleteOutline size={18} />
                                                                    </button>
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                    {summary && (
                                                        <tfoot className="bg-gray-100 font-bold border-t-2 border-gray-300 text-sm">
                                                            <tr>
                                                                <td colSpan="2" className="px-4 py-3.5 text-right uppercase text-xs tracking-wider text-gray-700">Total Stock & Valuation:</td>
                                                                <td className="px-4 py-3.5 text-indigo-700 font-mono">
                                                                    {summary.totalPackets} pkts <span className="text-xs text-gray-500 font-normal">({summary.totalPieces} pcs)</span>
                                                                </td>
                                                                <td className="px-4 py-3.5 text-gray-400 font-mono text-xs">-</td>
                                                                {isOwner && summary.totalCostValuation !== null && summary.totalCostValuation !== undefined ? (
                                                                    <td className="px-4 py-3.5 text-amber-700 font-mono">₹{summary.totalCostValuation.toLocaleString()}</td>
                                                                ) : isOwner ? (
                                                                    <td className="px-4 py-3.5 text-gray-400 font-mono text-xs">-</td>
                                                                ) : null}
                                                                <td className="px-4 py-3.5 text-emerald-700 font-mono">₹{summary.totalSellingValuation.toLocaleString()}</td>
                                                                <td colSpan="2" className="px-4 py-3.5"></td>
                                                            </tr>
                                                        </tfoot>
                                                    )}
                                                </table>
                                            </div>
                                        </div>

                                        <div className="flex justify-center mt-4">
                                            <Pagination links={products.links} />
                                        </div>
                                    </section>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Quick Damaged / Shop Use Modal */}
            <Modal show={showAdjustModal} onClose={() => setShowAdjustModal(false)} maxWidth="lg">
                <div className="p-6">
                    <div className="flex items-center justify-between pb-3 border-b border-gray-100">
                        <div className="flex items-center gap-2">
                            <div className="p-2 bg-rose-50 text-rose-600 rounded-lg">
                                <FaRecycle size={18} />
                            </div>
                            <div>
                                <h3 className="text-base font-bold text-gray-900">
                                    Record Damaged / Shop Use Note
                                </h3>
                                {targetProduct && (
                                    <p className="text-xs text-gray-500">
                                        Product: <strong className="text-gray-800">{targetProduct.name}</strong> (In Stock: {targetProduct.purchased_packets} pkts)
                                    </p>
                                )}
                            </div>
                        </div>
                        <button onClick={() => setShowAdjustModal(false)} className="text-gray-400 hover:text-gray-600 text-lg font-bold">
                            &times;
                        </button>
                    </div>

                    <form onSubmit={handleAdjustSubmit} className="mt-4 space-y-4">
                        <div>
                            <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                                Note / Reason Category
                            </label>
                            <div className="grid grid-cols-2 gap-2 text-xs">
                                {[
                                    { key: 'damage', label: 'Damaged / Broken', color: 'border-red-400 bg-red-50 text-red-700' },
                                    { key: 'expired', label: 'Expired Goods', color: 'border-amber-400 bg-amber-50 text-amber-700' },
                                    { key: 'shop_use', label: 'Used in Shop (Reused)', color: 'border-blue-400 bg-blue-50 text-blue-700' },
                                    { key: 'return_restock', label: 'Return & Restocked', color: 'border-emerald-400 bg-emerald-50 text-emerald-700' },
                                ].map((cat) => (
                                    <button
                                        key={cat.key}
                                        type="button"
                                        onClick={() => setAdjustData('type', cat.key)}
                                        className={`p-2.5 rounded-lg border text-left font-medium transition-all ${
                                            adjustData.type === cat.key
                                                ? `${cat.color} border-2 font-bold shadow-2xs`
                                                : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50'
                                        }`}
                                    >
                                        {cat.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                    Quantity (Packets)
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    value={adjustData.quantity}
                                    onChange={(e) => setAdjustData('quantity', e.target.value)}
                                    className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                                    required
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                    Date
                                </label>
                                <input
                                    type="date"
                                    value={adjustData.adjustment_date}
                                    onChange={(e) => setAdjustData('adjustment_date', e.target.value)}
                                    className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                                    required
                                />
                            </div>
                        </div>

                        {adjustData.type === 'shop_use' && (
                            <div className="bg-blue-50 border border-blue-200 rounded-lg p-2.5 flex items-start gap-2.5 text-xs text-blue-900">
                                <input
                                    type="checkbox"
                                    id="quick_overhead_exp"
                                    checked={adjustData.create_overhead_expense}
                                    onChange={(e) => setAdjustData('create_overhead_expense', e.target.checked)}
                                    className="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                />
                                <label htmlFor="quick_overhead_exp" className="cursor-pointer">
                                    <strong className="block">Add as Dokan Overhead Expense</strong>
                                    Dokan Sathi will log cost into Overhead Costs automatically.
                                </label>
                            </div>
                        )}

                        <div>
                            <label className="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1">
                                Note / Reason Details
                            </label>
                            <input
                                type="text"
                                placeholder="e.g. Broken packaging, used in cleaning counter..."
                                value={adjustData.note}
                                onChange={(e) => setAdjustData('note', e.target.value)}
                                className="w-full text-sm py-2 px-3 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500"
                            />
                        </div>

                        {targetProduct && isOwner && (
                            <div className="p-2.5 bg-gray-50 border border-gray-200 rounded-lg flex items-center justify-between text-xs">
                                <span className="text-gray-500">Inventory value impact:</span>
                                <span className="font-bold font-mono text-gray-900 text-sm">
                                    ₹{Math.round((parseFloat(adjustData.quantity) || 0) * (parseFloat(targetProduct.cost_rate) || 0) * 100) / 100}
                                </span>
                            </div>
                        )}

                        <div className="flex justify-end gap-2.5 pt-3 border-t border-gray-100">
                            <SecondaryButton onClick={() => setShowAdjustModal(false)}>
                                Cancel
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={adjustProcessing}>
                                {adjustProcessing ? 'Saving...' : 'Save Note & Adjust'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>
        </AuthenticatedLayout>);
}
