export const PAID_BY_LABELS = { cash: 'Cash', bank: 'Bank / UPI' };

/** Cash or bank. `noneLabel` adds a third choice for when no money was paid. */
export default function PaidByPicker({ value, onChange, label = 'Paid by', noneLabel = null }) {
    const options = [...Object.entries(PAID_BY_LABELS), ...(noneLabel ? [['', noneLabel]] : [])];

    return (
        <div role="group" aria-label={label}>
            <span className="mb-1 block text-xs font-medium text-gray-700">{label}</span>
            <div className={`grid gap-1.5 text-xs ${noneLabel ? 'grid-cols-3' : 'grid-cols-2'}`}>
                {options.map(([key, name]) => (
                    <button
                        key={key}
                        type="button"
                        aria-pressed={(value || '') === key}
                        onClick={() => onChange(key)}
                        className={`rounded-lg border px-2 py-2 font-bold transition-colors ${
                            (value || '') === key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100'
                        }`}
                    >
                        {name}
                    </button>
                ))}
            </div>
        </div>
    );
}
