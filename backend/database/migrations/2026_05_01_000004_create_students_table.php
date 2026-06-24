<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('cne')->unique();
            $table->string('nom');
            $table->string('prenom');
            $table->string('email_personnel')->nullable();
            $table->string('email_academique')->nullable();
            $table->string('telephone')->nullable();
            $table->string('filiere_nom')->nullable();
            $table->foreignId('groupe_id')->nullable()->constrained('groupes')->onDelete('set null');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
