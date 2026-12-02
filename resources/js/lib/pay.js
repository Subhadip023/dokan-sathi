/** One-line summary of how a staff member is paid, e.g. "₹8,000/month + 10% of profit". */
export function payLabel(m) {
    const parts = [];
    const inr = (n) => `₹${Number(n || 0).toLocaleString('en-IN')}`;
    if (m.salary_type === 'monthly') parts.push(`${inr(m.salary_amount)}/month`);
    if (m.salary_type === 'daily') parts.push(`${inr(m.salary_amount)}/day`);
    if (m.commission_type === 'profit') parts.push(`${Number(m.commission_rate)}% of profit`);
    if (m.commission_type === 'sales') parts.push(`${Number(m.commission_rate)}% of sales`);
    return parts.length ? parts.join(' + ') : null;
}
