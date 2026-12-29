// Customer-group pricing. Mirrors App\Models\CoustomerGroup::calculateSellingPrice; the server
// re-checks the rate when labelling discounts, so this only pre-fills the price shown.
export const DISCOUNT_TYPE_PERCENTAGE = 1;
export const DISCOUNT_TYPE_FIXED = 2;
export const DISCOUNT_TYPE_COST_PLUS = 3;

export const calculateGroupRate = (product, group) => {
    if (!product) return 0;
    const sellingRate = parseFloat(product.selling_rate) || 0;
    if (!group || !group.is_active) {
        return sellingRate;
    }
    const costRate = parseFloat(product.cost_rate) || 0;
    const discountVal = parseFloat(group.discount_value) || 0;
    const type = parseInt(group.discount_type);

    if (type === DISCOUNT_TYPE_PERCENTAGE) {
        return Math.max(0, Math.round((sellingRate - (sellingRate * (discountVal / 100))) * 100) / 100);
    } else if (type === DISCOUNT_TYPE_FIXED) {
        return Math.max(0, Math.round((sellingRate - discountVal) * 100) / 100);
    } else if (type === DISCOUNT_TYPE_COST_PLUS) {
        return Math.max(0, Math.round((costRate + discountVal) * 100) / 100);
    }
    return sellingRate;
};

// This customer's fixed price for the product, or null. Mirrors App\Models\CustomerPrice.
export const getFixedPrice = (product, customer) => {
    const row = product && customer?.prices?.find((p) => String(p.product_id) === String(product.id));
    return row ? parseFloat(row.price) : null;
};

// The customer's own list price: fixed price, else the normal selling price.
// Mirrors App\Models\Coustomer::listPriceFor; used when the rate box is left empty.
export const getListRate = (product, customer) =>
    getFixedPrice(product, customer) ?? (parseFloat(product?.selling_rate) || 0);

// Price to pre-fill: fixed price, then group price, then normal selling price.
export const getEffectiveRate = (product, customer) =>
    getFixedPrice(product, customer) ?? calculateGroupRate(product, customer?.group);
