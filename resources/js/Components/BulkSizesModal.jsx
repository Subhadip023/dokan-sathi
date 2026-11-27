import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'react-hot-toast';
import { FaMagic, FaPlus, FaTrash } from 'react-icons/fa';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import ProductImagesInput from '@/Components/ProductImagesInput';

const MAX_SIZES = 30;

const emptyRow = (packetSize = 1) => ({
    variant_label: '',
    packet_size: packetSize,
    cost_rate: '',
    selling_rate: '',
    purchased_packets: 0,
});

const initialData = (dokanId) => ({
    dokan_id: dokanId,
    family_name: '',
    description: '',
    reorder_level: 5,
    sizes: [emptyRow(), emptyRow(), emptyRow()],
    images: [],
});

const inputCls =
    'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';

/**
 * "Add several sizes at once": one family name + a table with one row per size.
 * Saves every size as its own product in the family (see ProductController@bulkStore).
 */
export default function BulkSizesModal({ show, onClose, dokanId, families = [] }) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm(initialData(dokanId));
    const [gen, setGen] = useState({ from: 1, to: 6, step: 1, unit: 'inch', packet_size: 100 });

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const setRow = (idx, field, value) =>
        setData('sizes', data.sizes.map((row, i) => (i === idx ? { ...row, [field]: value } : row)));

    const addRow = () => {
        if (data.sizes.length >= MAX_SIZES) return;
        const last = data.sizes[data.sizes.length - 1];
        setData('sizes', [...data.sizes, emptyRow(last?.packet_size || 1)]);
    };

    const removeRow = (idx) => setData('sizes', data.sizes.filter((_, i) => i !== idx));

    // Fill the table with "1 inch … 6 inch" style rows. Rows already filled in are kept.
    const generate = () => {
        const from = parseFloat(gen.from);
        const to = parseFloat(gen.to);
        const step = parseFloat(gen.step) || 1;
        if (isNaN(from) || isNaN(to) || to < from || step <= 0) {
            toast.error('Check the from / to / step values');
            return;
        }
        const labels = [];
        for (let n = from; n <= to + 1e-9 && labels.length < MAX_SIZES; n += step) {
            const num = Number.isInteger(n) ? n : parseFloat(n.toFixed(2));
            labels.push(`${num}${gen.unit.trim() ? ' ' + gen.unit.trim() : ''}`);
        }
        const kept = data.sizes.filter((r) => r.variant_label.trim() || r.selling_rate !== '' || r.cost_rate !== '');
        const existing = new Set(kept.map((r) => r.variant_label.trim().toLowerCase()));
        const added = labels
            .filter((l) => !existing.has(l.toLowerCase()))
            .map((l) => ({ ...emptyRow(gen.packet_size || 1), variant_label: l }));
        setData('sizes', [...kept, ...added].slice(0, MAX_SIZES));
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('products.bulk-store'), {
            forceFormData: true,
            onSuccess: () => {
                toast.success(`${data.sizes.length} sizes added`);
                close();
            },
            onError: () => toast.error('Please fix the highlighted fields'),
        });
    };

    const err = (idx, field) => errors[`sizes.${idx}.${field}`];
    const imageError = Object.entries(errors).find(([k]) => k === 'images' || k.startsWith('images.'))?.[1];

    const rowFields = [
        { field: 'packet_size', label: 'Pcs / packet', type: 'number', min: 1, inputMode: 'numeric' },
        { field: 'cost_rate', label: 'Cost rate ₹', type: 'number', min: 0, step: '0.01', inputMode: 'decimal' },
        { field: 'selling_rate', label: 'Selling rate ₹', type: 'number', min: 0, step: '0.01', inputMode: 'decimal' },
        { field: 'purchased_packets', label: 'Stock (pkts)', type: 'number', min: 0, inputMode: 'numeric' },
    ];

    return (
        <Modal show={show} onClose={close} maxWidth="4xl">
            <form onSubmit={submit} className="p-4 text-gray-900 sm:p-6">
                <h2 className="text-lg font-semibold">Add several sizes at once</h2>
                <p className="mt-1 text-sm text-gray-500">
                    Each size is saved as its own product (own stock and prices) and grouped under one family.
                </p>

                {/* Family */}
                <div className="mt-4 grid gap-3 md:grid-cols-3">
                    <div className="md:col-span-2">
                        <label className="block text-sm font-medium text-gray-700">Product family</label>
                        <input
                            list="bulk-product-families"
                            className={`mt-1 ${inputCls}`}
                            placeholder="e.g. White Medicine Paper Envelope"
                            value={data.family_name}
                            onChange={(e) => setData('family_name', e.target.value)}
                            autoFocus
                        />
                        <datalist id="bulk-product-families">
                            {families.map((f) => <option key={f.id} value={f.name} />)}
                        </datalist>
                        {errors.family_name && <p className="mt-1 text-sm text-red-600">{errors.family_name}</p>}
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-gray-700">Reorder level (pkts)</label>
                        <input
                            type="number"
                            min="0"
                            inputMode="numeric"
                            className={`mt-1 ${inputCls}`}
                            value={data.reorder_level}
                            onChange={(e) => setData('reorder_level', e.target.value)}
                        />
                        {errors.reorder_level && <p className="mt-1 text-sm text-red-600">{errors.reorder_level}</p>}
                    </div>
                </div>

                {/* Quick generator */}
                <div className="mt-4 rounded-lg border border-indigo-100 bg-indigo-50/60 p-3">
                    <p className="flex items-center gap-1.5 text-sm font-semibold text-indigo-800">
                        <FaMagic size={12} /> Quick fill sizes
                    </p>
                    <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-6 sm:items-end">
                        {[
                            ['from', 'From', 'number'],
                            ['to', 'To', 'number'],
                            ['step', 'Step', 'number'],
                            ['unit', 'Unit', 'text'],
                            ['packet_size', 'Pcs / packet', 'number'],
                        ].map(([key, label, type]) => (
                            <label key={key} className="block">
                                <span className="block text-[11px] font-semibold uppercase text-gray-500">{label}</span>
                                <input
                                    type={type}
                                    step="any"
                                    className={`mt-0.5 ${inputCls}`}
                                    placeholder={key === 'unit' ? 'inch, g, ml…' : ''}
                                    value={gen[key]}
                                    onChange={(e) => setGen((g) => ({ ...g, [key]: e.target.value }))}
                                />
                            </label>
                        ))}
                        <button
                            type="button"
                            onClick={generate}
                            className="col-span-2 rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-700 sm:col-span-1"
                        >
                            Fill rows
                        </button>
                    </div>
                    <p className="mt-1.5 text-xs text-gray-500">
                        Example: 1 to 6, unit “inch” → 1 inch, 2 inch … 6 inch. Then enter the prices below.
                    </p>
                </div>

                {/* Size rows */}
                {errors.sizes && <p className="mt-3 text-sm text-red-600">{errors.sizes}</p>}

                {/* Desktop header */}
                <div className="mt-4 hidden grid-cols-[1.4fr_repeat(4,1fr)_2rem] gap-2 px-1 text-[11px] font-semibold uppercase text-gray-500 md:grid">
                    <span>Size</span>
                    {rowFields.map((f) => <span key={f.field}>{f.label}</span>)}
                    <span></span>
                </div>

                <div className="mt-2 space-y-2 md:mt-1">
                    {data.sizes.map((row, idx) => (
                        <div
                            key={idx}
                            className="grid grid-cols-2 gap-2 rounded-lg border border-gray-200 p-3 md:grid-cols-[1.4fr_repeat(4,1fr)_2rem] md:items-start md:border-0 md:p-1"
                        >
                            <div className="col-span-2 flex items-start gap-2 md:col-span-1">
                                <label className="block flex-1">
                                    <span className="block text-[11px] font-semibold uppercase text-gray-500 md:hidden">Size</span>
                                    <input
                                        className={inputCls}
                                        placeholder={`e.g. ${idx + 1} inch`}
                                        value={row.variant_label}
                                        onChange={(e) => setRow(idx, 'variant_label', e.target.value)}
                                    />
                                    {err(idx, 'variant_label') && <p className="mt-0.5 text-xs text-red-600">{err(idx, 'variant_label')}</p>}
                                </label>
                                <button
                                    type="button"
                                    onClick={() => removeRow(idx)}
                                    className="mt-5 rounded p-2 text-red-500 hover:bg-red-50 md:hidden"
                                    title="Remove size"
                                >
                                    <FaTrash size={12} />
                                </button>
                            </div>
                            {rowFields.map((f) => (
                                <label key={f.field} className="block">
                                    <span className="block text-[11px] font-semibold uppercase text-gray-500 md:hidden">{f.label}</span>
                                    <input
                                        type={f.type}
                                        min={f.min}
                                        step={f.step}
                                        inputMode={f.inputMode}
                                        className={`${inputCls} font-mono`}
                                        value={row[f.field]}
                                        onChange={(e) => setRow(idx, f.field, e.target.value)}
                                    />
                                    {err(idx, f.field) && <p className="mt-0.5 text-xs text-red-600">{err(idx, f.field)}</p>}
                                </label>
                            ))}
                            <button
                                type="button"
                                onClick={() => removeRow(idx)}
                                className="hidden h-9 items-center justify-center rounded text-red-500 hover:bg-red-50 md:flex"
                                title="Remove size"
                            >
                                <FaTrash size={12} />
                            </button>
                        </div>
                    ))}
                </div>

                {data.sizes.length < MAX_SIZES && (
                    <button
                        type="button"
                        onClick={addRow}
                        className="mt-2 flex w-full items-center justify-center gap-1.5 rounded-lg border border-dashed border-gray-300 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50"
                    >
                        <FaPlus size={11} /> Add size row
                    </button>
                )}

                {data.family_name.trim() && data.sizes.some((r) => r.variant_label.trim()) && (
                    <p className="mt-2 text-xs text-gray-500">
                        Products will be named like{' '}
                        <strong className="text-gray-700">
                            “{data.family_name.trim()} {data.sizes.find((r) => r.variant_label.trim()).variant_label.trim()}”
                        </strong>
                    </p>
                )}

                {/* Shared details */}
                <div className="mt-4 space-y-4">
                    <ProductImagesInput
                        files={data.images}
                        error={imageError}
                        onChange={({ files }) => setData('images', files)}
                    />
                    <p className="-mt-2 text-xs text-gray-500">Family photos are shown for every size.</p>

                    <div>
                        <label className="block text-sm font-medium text-gray-700">Description (all sizes)</label>
                        <textarea
                            rows={2}
                            className={`mt-1 ${inputCls}`}
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                        />
                    </div>
                </div>

                <div className="mt-5 flex justify-end gap-3">
                    <SecondaryButton onClick={close}>Cancel</SecondaryButton>
                    <PrimaryButton type="submit" disabled={processing}>
                        {processing ? 'Saving…' : `Save ${data.sizes.length} size${data.sizes.length === 1 ? '' : 's'}`}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
