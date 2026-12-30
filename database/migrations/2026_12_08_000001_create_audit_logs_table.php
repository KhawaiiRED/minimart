<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_logs')) return;
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event', 30); // created / updated / deleted
            $table->string('subject_type', 60)->default('product');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_name', 200)->nullable();
            $table->json('changes')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'event']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
