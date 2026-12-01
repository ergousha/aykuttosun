<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('content_stats_daily', 'likes')) {
            return;
        }

        Schema::table('content_stats_daily', static function (Blueprint $table): void {
            $table->unsignedInteger('likes')->default(0)->after('listens');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('content_stats_daily', 'likes')) {
            return;
        }

        Schema::table('content_stats_daily', static function (Blueprint $table): void {
            $table->dropColumn('likes');
        });
    }
};
