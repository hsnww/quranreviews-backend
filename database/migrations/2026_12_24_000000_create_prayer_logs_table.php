<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سجل «التكبيرة الأولى»: لكل مستخدم ويوم وصلاة حالة واحدة (أدركها / فاتته).
        Schema::create('prayer_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('prayer', 10); // fajr | dhuhr | asr | maghrib | isha
            $table->string('status', 10); // caught | missed
            $table->timestamps();

            $table->unique(['user_id', 'date', 'prayer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prayer_logs');
    }
};
