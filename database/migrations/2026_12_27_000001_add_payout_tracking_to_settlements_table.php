<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            if (! Schema::hasColumn('settlements', 'payout_id')) {
                $table->string('payout_id', 64)->nullable()->after('payout_reference');
            }
            if (! Schema::hasColumn('settlements', 'payout_at')) {
                $table->timestamp('payout_at')->nullable()->after('payout_id');
            }
            if (! Schema::hasColumn('settlements', 'payout_status')) {
                // pending|processing|approved|rejected
                $table->string('payout_status', 20)->nullable()->after('payout_at');
            }
        });

        // Índice para saber rápido si un charge ya fue liquidado (settlement no cancelado).
        Schema::table('settlement_items', function (Blueprint $table) {
            $table->index(['reference_type', 'reference_id'], 'settlement_items_ref_type_id_idx');
        });

        Schema::table('payout_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('payout_accounts', 'document_type')) {
                $table->string('document_type', 10)->nullable()->after('holder_name'); // DNI|CUIT|CUIL
            }
            if (! Schema::hasColumn('payout_accounts', 'document_number')) {
                $table->string('document_number', 20)->nullable()->after('document_type');
            }
            if (! Schema::hasColumn('payout_accounts', 'mp_bank_id')) {
                $table->string('mp_bank_id', 30)->nullable()->after('bank'); // id banco MP
            }
            if (! Schema::hasColumn('payout_accounts', 'branch')) {
                $table->string('branch', 30)->nullable()->after('mp_bank_id');
            }
            if (! Schema::hasColumn('payout_accounts', 'account_type')) {
                $table->string('account_type', 20)->nullable()->after('branch'); // checking|savings
            }
        });
    }

    public function down(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            $cols = array_values(array_filter(['payout_id', 'payout_at', 'payout_status'], fn ($c) => Schema::hasColumn('settlements', $c)));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('settlement_items', function (Blueprint $table) {
            $table->dropIndex('settlement_items_ref_type_id_idx');
        });

        Schema::table('payout_accounts', function (Blueprint $table) {
            $cols = array_values(array_filter(['document_type', 'document_number', 'mp_bank_id', 'branch', 'account_type'], fn ($c) => Schema::hasColumn('payout_accounts', $c)));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
