<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anslet_knowledge_base_images', function (Blueprint $table) {
            // Imported snapshots have no uploader and keep their original references.
            $table->string('uploaded_by')->nullable();
            $table->char('article_id', 64)->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->string('storage_disk')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('anslet_knowledge_base_images')->whereNotNull('uploaded_by')->exists()) {
            throw new RuntimeException('Remove uploaded article images before rolling back.');
        }

        Schema::table('anslet_knowledge_base_images', function (Blueprint $table) {
            $table->dropIndex(['article_id']);
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['uploaded_by', 'article_id', 'expires_at', 'storage_disk']);
        });
    }
};
