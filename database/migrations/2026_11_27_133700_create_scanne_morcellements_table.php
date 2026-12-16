<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scanne_morcellements', function (Blueprint $table) {
            $table->id();
            $table->string('numero_tf');
            $table->string('nature', 2);
            $table->string('fichier_pdf');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['numero_tf', 'nature']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scanne_morcellements');
    }
};
