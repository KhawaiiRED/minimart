<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'packaging_unit')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('packaging_unit', 30)->nullable()->after('unit');
                $table->integer('units_per_package')->default(1)->after('packaging_unit');
            });
        }

        foreach (['stock_batches', 'stock_movements'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    if (!Schema::hasColumn($tbl, 'input_quantity')) {
                        $table->integer('input_quantity')->nullable();
                    }
                    if (!Schema::hasColumn($tbl, 'input_unit')) {
                        $table->string('input_unit', 30)->nullable();
                    }
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['packaging_unit', 'units_per_package']);
        });
        foreach (['stock_batches', 'stock_movements'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->dropColumn(['input_quantity', 'input_unit']);
                });
            }
        }
    }
};
