// Mirrors App\Models\Product::UNITS. 'pcs' is counted in whole packets; everything else is sold loose.
export const UNITS = {
    pcs: 'Pieces / Packets',
    kg: 'Kilogram (kg)',
    g: 'Gram (g)',
    litre: 'Litre',
    ml: 'Millilitre (ml)',
};

export const isLoose = (unit) => !!unit && unit !== 'pcs';

/** Step for <input type="number">: whole packets, or grams-level precision for loose goods. */
export const qtyStep = (unit) => (isLoose(unit) ? '0.001' : '1');

/** Smallest sellable quantity. */
export const qtyMin = (unit) => (isLoose(unit) ? '0.001' : '1');

/** Parse a typed quantity: decimals (3 places) for loose goods, whole numbers for packets. */
export const parseQty = (value, unit) => {
    const n = parseFloat(value);
    if (!Number.isFinite(n)) return 0;
    return isLoose(unit) ? Math.round(n * 1000) / 1000 : Math.trunc(n);
};

/** Trim float noise: 17.500000001 -> 17.5, 5 -> 5. */
export const cleanQty = (value) => Math.round((parseFloat(value) || 0) * 1000) / 1000;

/** "2.5 kg" for loose goods, "3 pkts" for packets. */
export const formatQty = (qty, unit, { short = true } = {}) => {
    const n = cleanQty(qty);
    if (isLoose(unit)) return `${n} ${unit}`;
    if (!short) return `${n} packet${n === 1 ? '' : 's'}`;
    return `${n} pkt${n === 1 ? '' : 's'}`;
};

/** Label for a rate: "/kg" or "/pkt". */
export const perUnit = (unit) => (isLoose(unit) ? `/${unit}` : '/pkt');
