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

export const getEffectiveRate = (product, customer) => {
    if (!product) return 0;
    if (customer && customer.group && customer.group.is_active) {
        return calculateGroupRate(product, customer.group);
    }
    return parseFloat(product.selling_rate) || 0;
};
