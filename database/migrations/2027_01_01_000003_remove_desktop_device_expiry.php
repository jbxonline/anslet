<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only carry forward connections that are still authorised.
        DB::table('anslet_desktop_devices')->where('expires_at', '<=', now())->delete();
        Schema::table('anslet_desktop_devices', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('anslet_desktop_devices', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->index();
        });
        DB::table('anslet_desktop_devices')->update(['expires_at' => now()->addDays(30)]);
        Schema::table('anslet_desktop_devices', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable(false)->change();
        });
    }
};
