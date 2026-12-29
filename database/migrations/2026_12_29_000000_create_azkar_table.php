<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * أذكار تطبيق الجوال. النصوص الأولى من «حصن المسلم» وتُدخل هنا مرة واحدة،
     * فلا يعيد النشر ما عُدّل أو حُذف من لوحة الإدارة.
     */
    public function up(): void
    {
        Schema::create('azkar', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20);
            $table->text('text');
            $table->unsignedSmallInteger('count')->default(1);
            /** كيفية الذكر أو وقته */
            $table->text('note')->nullable();
            $table->text('virtue')->nullable();
            $table->text('source')->nullable();
            /** أسماء الصلوات التي يخصها الذكر، أو null لكل الصلوات */
            $table->json('prayers')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['category', 'sort_order']);
        });

        $azkar = json_decode(
            file_get_contents(database_path('data/azkar.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $order = [];
        foreach ($azkar as $zikr) {
            $category = $zikr['category'];
            $order[$category] = ($order[$category] ?? 0) + 1;
            DB::table('azkar')->insert([
                ...$zikr,
                'prayers' => $zikr['prayers'] === null ? null : json_encode($zikr['prayers']),
                'sort_order' => $order[$category],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('azkar');
    }
};
