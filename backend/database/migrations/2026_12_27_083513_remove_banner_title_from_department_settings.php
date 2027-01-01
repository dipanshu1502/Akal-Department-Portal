<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('department_settings', 'banner_title')) {
            Schema::table('department_settings', function (Blueprint $table) {
                $table->dropColumn('banner_title');
            });
        }

        if (Schema::hasTable('content_revisions')) {
            DB::table('content_revisions')
                ->where('model_type', 'settings')
                ->select(['id', 'payload'])
                ->orderBy('id')
                ->get()
                ->each(function ($revision): void {
                    $payload = json_decode((string) $revision->payload, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($payload) || ! array_key_exists('banner_title', $payload)) {
                        return;
                    }

                    unset($payload['banner_title']);
                    DB::table('content_revisions')
                        ->where('id', $revision->id)
                        ->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
                });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('department_settings', 'banner_title')) {
            Schema::table('department_settings', function (Blueprint $table) {
                $table->string('banner_title')->nullable();
            });
        }
    }
};
