<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 自動のやることの日数を会社ごとに変える表をやめる。
    // 日数は config/status_todos.php に固定で書き、日付は todos.due_date に入れて1件ずつ直せるようにする。
    // もとの create のファイルは、手元の DB で流れているので消さずに残す
    public function up(): void
    {
        Schema::dropIfExists('todo_deadline_rules');
    }

    // 戻すときは、もとの create と同じ形で作り直す
    public function down(): void
    {
        Schema::create('todo_deadline_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('company_id')->constrained()->restrictOnDelete();
            $table->string('key');
            $table->unsignedSmallInteger('days');
            $table->timestamps();

            $table->unique(['company_id', 'key']);
        });
    }
};
