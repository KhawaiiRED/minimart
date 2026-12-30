<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->string('period', 20); // daily, weekly, monthly
            $table->integer('horizon'); // 7, 30, 90 days
            $table->decimal('confidence_level', 5, 2)->default(95.00);
            $table->string('status', 30)->default('pending'); // pending, completed, failed
            $table->timestamps();
        });

        Schema::create('forecast_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forecast_id')->constrained('forecasts')->onDelete('cascade');
            $table->date('forecast_date');
            $table->decimal('predicted_sales', 12, 2);
            $table->decimal('lower_bound', 12, 2)->nullable();
            $table->decimal('upper_bound', 12, 2)->nullable();
            $table->decimal('actual_sales', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forecast_results');
        Schema::dropIfExists('forecasts');
    }
};
