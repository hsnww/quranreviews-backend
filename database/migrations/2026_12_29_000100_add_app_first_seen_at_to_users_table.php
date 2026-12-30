<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // أول طلب من تطبيق الجوال بحساب المستخدم؛ null لمن لم يستعمل التطبيق.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('app_first_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('app_first_seen_at');
        });
    }
};
