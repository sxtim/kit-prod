<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('slider_main_pages', function (Blueprint $table): void {
            $table->string('img_mobile')->nullable()->after('img');
        });
    }

    public function down(): void
    {
        Schema::table('slider_main_pages', function (Blueprint $table): void {
            $table->dropColumn('img_mobile');
        });
    }
};
