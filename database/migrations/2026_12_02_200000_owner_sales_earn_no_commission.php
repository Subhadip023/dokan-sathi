<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Sold by" is for staff only. Between #16 and this fix, the owner's own sales were credited
 * to the owner; clear those, and remove any commission set on store owners.
 */
return new class extends Migration
{
    public function up(): void
    {
        $owners = DB::table('dokans')->pluck('owner_id', 'id'); // dokan_id => owner_id

        foreach ($owners as $dokanId => $ownerId) {
            DB::table('sales')
                ->where('dokan_id', $dokanId)
                ->where('sold_by', $ownerId)
                ->update(['sold_by' => null]);
        }

        DB::table('users')
            ->whereIn('id', $owners->values()->filter()->unique())
            ->update(['commission_type' => 'none', 'commission_rate' => 0]);
    }

    public function down(): void
    {
        // Data clean-up only; nothing to restore.
    }
};
