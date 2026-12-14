<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            $table->unsignedInteger('token_count')->nullable();
            $table->unsignedInteger('page_number')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'chunk_index']);
            $table->index('user_id');
        });

        $this->addEmbeddingColumn();
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
    }

    private function addEmbeddingColumn(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $dim = (int) config('chunknorris.embed_dim');

        if (in_array($driver, ['mariadb', 'mysql'], true)) {
            DB::statement("ALTER TABLE chunks ADD COLUMN embedding VECTOR({$dim}) NOT NULL AFTER page_number");

            return;
        }

        // SQLite / tests : stockage opaque (JSON float[] ou blob) — pas de MariaDB VECTOR.
        Schema::table('chunks', function (Blueprint $table) {
            $table->longText('embedding')->after('page_number');
        });
    }
};
