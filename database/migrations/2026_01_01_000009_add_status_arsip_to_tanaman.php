<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tanaman', function (Blueprint $table) {
            $table->boolean('status_arsip')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tanaman', fn (Blueprint $table) => $table->dropColumn('status_arsip'));
    }
};
