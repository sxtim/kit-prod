<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `slider_main_pages` MODIFY `link` TEXT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `slider_main_pages` MODIFY `link` VARCHAR(255) NULL');
    }
};
