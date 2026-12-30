<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 50)->nullable()->after('remember_token');
        });

        DB::statement('UPDATE users SET role = (SELECT slug FROM roles WHERE roles.id = users.role_id)');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn('role_id');
            $table->string('role', 50)->nullable(false)->change();
        });

        Schema::dropIfExists('forecast_results');
        Schema::dropIfExists('forecasts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('stocks');
        Schema::dropIfExists('roles');
    }

    public function down(): void
    {
        //
    }
};
