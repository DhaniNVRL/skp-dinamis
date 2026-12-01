<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('signatories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('signature_path');
            $table->string('stamped_signature_path');
            $table->timestamps();
        });
        Schema::table('operational_documents', function (Blueprint $table) {
            $table->foreignId('signatory_id')->nullable()->constrained('signatories')->restrictOnDelete();
            $table->string('signature_type')->nullable();
            $table->string('signatory_position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('operational_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signatory_id');
            $table->dropColumn(['signature_type', 'signatory_position']);
        });
        Schema::dropIfExists('signatories');
    }
};
