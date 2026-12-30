<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->restrictOnDelete();
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->string('device_id', 36)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->unsignedInteger('extra_minutes')->default(0);
            $table->timestamp('deadline_at')->nullable();
            $table->json('exam_snapshot')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('score', 8, 2)->nullable();
            $table->json('category_scores')->nullable();
            $table->boolean('passed')->nullable();
            $table->string('status')->default('not_started');
            $table->timestamps();

            $table->unique(['exam_session_id', 'participant_id']);
            $table->index(['status', 'deadline_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
