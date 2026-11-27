import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'react-hot-toast';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

const inputCls =
    'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';

/** Words all names start with: ["Envelope 1 inch", "Envelope 2 inch"] -> "Envelope". */
function commonPrefix(names) {
    if (!names.length) return '';
    const split = names.map((n) => n.trim().split(/\s+/));
    const prefix = [];
    for (let i = 0; i < split[0].length; i++) {
        const word = split[0][i];
        if (split.every((w) => w[i]?.toLowerCase() === word.toLowerCase())) prefix.push(word);
        else break;
    }
    // A single product's whole name isn't a useful family guess.
    return names.length > 1 || prefix.length < split[0].length ? prefix.join(' ') : '';
}

/** "Envelope 4 inch" with family "Envelope" -> "4 inch". */
function guessLabel(product, familyName) {
    if (product.variant_label) return product.variant_label;
    const name = product.name.trim();
    const fam = familyName.trim();
    if (fam && name.toLowerCase().startsWith(fam.toLowerCase())) {
        return name.slice(fam.length).replace(/^[\s\-–—:,·]+/, '').trim();
    }
    return '';
}

/**
 * Group already-existing products into one family. Only family + size label are saved;
 * names, stock, prices and sales history are left untouched.
 */
export default function GroupProductsModal({ show, products = [], families = [], onClose, onDone }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({ family_name: '', items: [] });

    // Pre-fill whenever the modal opens with a new selection.
    useEffect(() => {
        if (!show) return;
        const existingFamilies = [...new Set(products.map((p) => p.family?.name).filter(Boolean))];
        const familyName = existingFamilies.length === 1 ? existingFamilies[0] : commonPrefix(products.map((p) => p.name));
        setData({
            family_name: familyName,
            items: products.map((p) => ({ id: p.id, variant_label: guessLabel(p, familyName) })),
        });
        clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show]);

    // Changing the family re-guesses sizes that the user hasn't typed themselves.
    const setFamily = (value) => {
        const oldGuesses = products.map((p) => guessLabel(p, data.family_name));
        setData({
            family_name: value,
            items: data.items.map((item, i) =>
                item.variant_label === oldGuesses[i] ? { ...item, variant_label: guessLabel(products[i], value) } : item,
            ),
        });
    };

    const setLabel = (idx, value) =>
        setData('items', data.items.map((item, i) => (i === idx ? { ...item, variant_label: value } : item)));

    const submit = (e) => {
        e.preventDefault();
        post(route('products.group'), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`${products.length} products grouped under “${data.family_name.trim()}”`);
                onDone();
            },
            onError: () => toast.error('Please fix the highlighted fields'),
        });
    };

    const movingFrom = [...new Set(products.map((p) => p.family?.name).filter((n) => n && n !== data.family_name.trim()))];

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={submit} className="p-4 text-gray-900 sm:p-6">
                <h2 className="text-lg font-semibold">Group {products.length} products as sizes</h2>
                <p className="mt-1 text-sm text-gray-500">
                    Only the family and size are saved. Names, stock, prices and sales history stay exactly as they are.
                </p>

                <div className="mt-4">
                    <label className="block text-sm font-medium text-gray-700">Product family</label>
                    <input
                        list="group-product-families"
                        className={`mt-1 ${inputCls}`}
                        placeholder="e.g. White Medicine Paper Envelope"
                        value={data.family_name}
                        onChange={(e) => setFamily(e.target.value)}
                        autoFocus
                    />
                    <datalist id="group-product-families">
                        {families.map((f) => <option key={f.id} value={f.name} />)}
                    </datalist>
                    {errors.family_name && <p className="mt-1 text-sm text-red-600">{errors.family_name}</p>}
                    {movingFrom.length > 0 && (
                        <p className="mt-1 text-xs text-amber-600">
                            Some products will move out of: {movingFrom.join(', ')}
                        </p>
                    )}
                </div>

                <div className="mt-4">
                    <div className="hidden grid-cols-[1fr_10rem] gap-3 px-1 text-[11px] font-semibold uppercase text-gray-500 sm:grid">
                        <span>Product (unchanged)</span>
                        <span>Size</span>
                    </div>
                    <div className="mt-1 max-h-[45vh] space-y-2 overflow-y-auto pr-1">
                        {products.map((p, idx) => (
                            <div key={p.id} className="grid grid-cols-1 gap-1.5 rounded-lg border border-gray-200 p-2.5 sm:grid-cols-[1fr_10rem] sm:items-center sm:gap-3">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold text-gray-900" title={p.name}>{p.name}</p>
                                    <p className="text-xs text-gray-500">
                                        ₹{p.selling_rate} · {p.packet_size} pcs/pkt · stock {p.purchased_packets}
                                    </p>
                                </div>
                                <div>
                                    <input
                                        className={inputCls}
                                        placeholder="e.g. 4 inch"
                                        value={data.items[idx]?.variant_label ?? ''}
                                        onChange={(e) => setLabel(idx, e.target.value)}
                                    />
                                    {errors[`items.${idx}.variant_label`] && (
                                        <p className="mt-0.5 text-xs text-red-600">{errors[`items.${idx}.variant_label`]}</p>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                    {errors.items && <p className="mt-1 text-sm text-red-600">{errors.items}</p>}
                </div>

                <div className="mt-5 flex justify-end gap-3">
                    <SecondaryButton onClick={onClose}>Cancel</SecondaryButton>
                    <PrimaryButton type="submit" disabled={processing || !data.family_name.trim()}>
                        {processing ? 'Saving…' : 'Group products'}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
