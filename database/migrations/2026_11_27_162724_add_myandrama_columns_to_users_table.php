<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->unique()->after('id');
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('profile_photo_path')->nullable()->after('email');
            $table->string('phone', 32)->nullable()->after('profile_photo_path');
            $table->string('locale', 8)->default('my')->after('phone');
            $table->string('status', 32)->default('active')->index()->after('locale');
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->timestamp('last_login_at')->nullable()->after('suspended_at');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'uuid',
                'username',
                'profile_photo_path',
                'phone',
                'locale',
                'status',
                'suspended_at',
                'last_login_at',
            ]);
        });
    }
};
