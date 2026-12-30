<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->json('snapshot');
            $table->foreignId('selected_option_id')->nullable()->constrained('question_options')->restrictOnDelete();
            $table->boolean('is_flagged')->default(false);
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'question_id']);
            $table->unique(['enrollment_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_questions');
    }
};
