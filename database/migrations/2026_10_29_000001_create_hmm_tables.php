<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hmm_settings')) {
            Schema::create('hmm_settings', function (Blueprint $table) {
                $table->id();
                $table->text('api_key')->nullable();
                $table->json('options');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('hmm_installations')) {
            Schema::create('hmm_installations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->unsignedBigInteger('mod_id');
                $table->unsignedBigInteger('file_id');
                $table->string('path', 240);
                $table->string('sha256', 64);
                $table->unsignedBigInteger('size');
                $table->boolean('enabled')->default(true);
                $table->json('metadata');
                $table->json('available')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();
                $table->unique(['server_id', 'mod_id']);
                $table->unique(['server_id', 'path']);
            });
        }
        if (!Schema::hasTable('hmm_operations')) {
            Schema::create('hmm_operations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('server_id')->index();
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('active_server')->nullable()->unique();
                $table->string('action', 24);
                $table->string('status', 32)->index();
                $table->string('error_code', 64)->nullable();
                $table->json('plan');
                $table->json('journal');
                $table->boolean('stop_approved')->default(false);
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {


        if (Schema::hasTable('hmm_settings')) {
            \Illuminate\Support\Facades\DB::table('hmm_settings')->update(['api_key' => null]);
        }
    }
};
