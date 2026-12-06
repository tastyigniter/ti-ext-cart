<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menus', function(Blueprint $table): void {
            $table->string('sku', 64)->nullable()->unique()->after('menu_name');
        });

        Schema::table('menu_option_values', function(Blueprint $table): void {
            $table->string('sku', 64)->nullable()->unique()->after('name');
        });
    }
};
