// Order the sizes of a product family the way a shopkeeper expects:
//  - numeric sizes by value: 1 inch, 2 inch ... 10 inch; 70g, 140g, 1kg
//  - anything else (Small / Medium / Large) in the order the sizes were added.

const UNIT_FACTORS = {
    mg: 0.001, g: 1, gm: 1, gms: 1, kg: 1000,
    ml: 1, l: 1000, ltr: 1000, litre: 1000, liter: 1000,
    mm: 1, cm: 10, m: 1000,
};

function sizeValue(label) {
    const match = String(label ?? '').trim().toLowerCase().match(/^(\d+(?:\.\d+)?)\s*([a-z]*)/);
    if (!match) return null;
    const unit = match[2].replace(/\.$/, '');
    return parseFloat(match[1]) * (UNIT_FACTORS[unit] ?? 1);
}

export default function sortSizes(products) {
    const values = products.map((p) => sizeValue(p.variant_label));
    const allNumeric = values.every((v) => v !== null);
    return products
        .map((p, i) => ({ p, v: values[i] }))
        .sort((a, b) => (allNumeric && a.v !== b.v ? a.v - b.v : a.p.id - b.p.id))
        .map(({ p }) => p);
}

/**
 * Reorder a product list so the sizes of each family sit together (in size order), at the
 * position of the family's first product. Products without a family keep their place.
 */
export function groupFamiliesTogether(products) {
    const families = new Map();
    for (const p of products) {
        if (!p.product_family_id) continue;
        if (!families.has(p.product_family_id)) families.set(p.product_family_id, []);
        families.get(p.product_family_id).push(p);
    }
    const out = [];
    const placed = new Set();
    for (const p of products) {
        if (!p.product_family_id) {
            out.push(p);
        } else if (!placed.has(p.product_family_id)) {
            placed.add(p.product_family_id);
            out.push(...sortSizes(families.get(p.product_family_id)));
        }
    }
    return out;
}
