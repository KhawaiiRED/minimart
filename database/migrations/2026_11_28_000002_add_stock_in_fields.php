<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Second Update (Supplier & Stock-In): introduce stock batches for FIFO
     * and extend stock_movements so every Stock-In records supplier, unit cost,
     * total cost, reference number, stock-in date and its batch.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_batches')) {
            Schema::create('stock_batches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
                $table->integer('quantity');
                $table->integer('remaining');
                $table->decimal('unit_cost', 12, 2)->default(0);
                $table->string('reference_number', 50)->nullable();
                $table->dateTime('stock_in_date')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('stock_movements', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_movements', 'supplier_id')) {
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete()->after('product_id');
            }
            if (!Schema::hasColumn('stock_movements', 'unit_cost')) {
                $table->decimal('unit_cost', 12, 2)->nullable()->after('quantity');
            }
            if (!Schema::hasColumn('stock_movements', 'total_cost')) {
                $table->decimal('total_cost', 12, 2)->nullable()->after('unit_cost');
            }
            if (!Schema::hasColumn('stock_movements', 'reference_number')) {
                $table->string('reference_number', 50)->nullable()->after('total_cost');
            }
            if (!Schema::hasColumn('stock_movements', 'stock_in_date')) {
                $table->dateTime('stock_in_date')->nullable()->after('reference_number');
            }
            if (!Schema::hasColumn('stock_movements', 'batch_id')) {
                $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete()->after('stock_in_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropForeign(['supplier_id']);
            $table->dropColumn(['supplier_id', 'unit_cost', 'total_cost', 'reference_number', 'stock_in_date', 'batch_id']);
        });
        Schema::dropIfExists('stock_batches');
    }
};
