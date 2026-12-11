<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table): void {
            if (! Schema::hasColumn('projects', 'brand_name')) {
                $table->string('brand_name', 160)->nullable()->after('client_name');
            }
            if (! Schema::hasColumn('projects', 'brand_aliases')) {
                $table->json('brand_aliases')->nullable()->after('brand_name');
            }
            if (! Schema::hasColumn('projects', 'owned_domains')) {
                $table->json('owned_domains')->nullable()->after('brand_aliases');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table): void {
            foreach (['brand_name', 'brand_aliases', 'owned_domains'] as $col) {
                if (Schema::hasColumn('projects', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
