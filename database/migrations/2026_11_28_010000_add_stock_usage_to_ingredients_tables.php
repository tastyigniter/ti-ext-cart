<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function(Blueprint $table): void {
            $table->string('unit', 32)->nullable();
        });

        // 0 means the ingredient is a label only and is never deducted from stock
        Schema::table('ingredientables', function(Blueprint $table): void {
            $table->unsignedInteger('quantity')->default(0);
        });
    }
};
