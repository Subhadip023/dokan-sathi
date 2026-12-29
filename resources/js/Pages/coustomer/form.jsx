import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { toast } from 'react-hot-toast';
import Input from '@/Components/Input';
import PrimaryButton from '@/Components/PrimaryButton';

/** Contact details only: opened from the billing screen, where the customer may be watching. */
export default function CustomerForm({ customer = null }) {
    const { auth, flash } = usePage().props;
    const { data, setData, post, put, processing, errors } = useForm({
        dokan_id: auth.current_dokan?.id,
        from_bill: true,
        name: customer?.name || '',
        shop_name: customer?.shop_name || '',
        phone: customer?.phone || '',
        email: customer?.email || '',
    });
    const title = customer ? 'Customer details' : 'New customer';

    const submit = (e) => {
        e.preventDefault();
        const options = { onError: () => toast.error('Please check the details') };
        if (customer) put(route('coustomers.update', customer.id), options);
        else post(route('coustomers.store'), options);
    };

    const field = (name, label, props = {}) => (
        <Input label={label} name={name} value={data[name]} onChange={(e) => setData(name, e.target.value)} error={errors[name]} {...props} />
    );

    return (
        <AuthenticatedLayout header={title}>
            <Head title={title} />
            <div className="mx-auto w-full max-w-xl px-4 py-6 sm:px-6">
                {flash.success && (
                    <p role="status" className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">
                        {flash.success} Close this tab to go back to your bill.
                    </p>
                )}
                <form onSubmit={submit} className="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    {field('name', 'Customer name', { required: true })}
                    {field('shop_name', 'Shop name (optional)')}
                    {field('phone', 'Phone number (optional)', { type: 'tel' })}
                    {field('email', 'Email (optional)', { type: 'email' })}
                    <p className="text-xs text-gray-500">Set the customer’s group on the Customers page.</p>
                    <div className="flex justify-end">
                        <PrimaryButton type="submit" disabled={processing}>{processing ? 'Saving…' : 'Save customer'}</PrimaryButton>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
