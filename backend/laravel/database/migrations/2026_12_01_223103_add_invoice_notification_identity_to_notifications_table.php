<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('facture_id')
                ->nullable()
                ->after('client_id')
                ->constrained('factures')
                ->nullOnDelete();
            $table->string('type', 50)->nullable()->after('facture_id');
            $table->string('deduplication_key', 150)->nullable()->after('type');
            $table->unique(['user_id', 'deduplication_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'deduplication_key']);
            $table->dropForeign(['facture_id']);
            $table->dropColumn(['facture_id', 'type', 'deduplication_key']);
        });
    }
};
