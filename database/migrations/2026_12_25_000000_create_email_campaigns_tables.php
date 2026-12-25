<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // إلغاء الاشتراك في رسائل التحديثات فقط؛ الرسائل الوظيفية (الاستعادة والتأكيد) تصل دائمًا.
            $table->timestamp('updates_unsubscribed_at')->nullable()->after('email_verified_at');
        });

        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('body');
            $table->boolean('include_verify_button')->default(false);
            $table->string('audience', 20)->default('verified');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('total_recipients')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('status', 10)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['email_campaign_id', 'user_id']);
            $table->index(['status', 'sent_at']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('email_campaign_recipients');
        Schema::dropIfExists('email_campaigns');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('updates_unsubscribed_at');
        });
    }
};
