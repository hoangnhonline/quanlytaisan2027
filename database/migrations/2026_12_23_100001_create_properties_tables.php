<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained();
            $table->string('type', 20)->index();
            $table->string('name');
            $table->string('address');
            $table->decimal('area_m2', 10, 2)->unsigned();
            $table->unsignedSmallInteger('desired_term_months')->nullable();
            $table->string('status', 20)->index();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained();
            $table->string('name');
            $table->string('status', 20)->index();
            $table->timestamps();

            $table->unique(['property_id', 'name']);
        });

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->nullable()->constrained();
            $table->foreignId('property_id')->nullable()->constrained();
            $table->string('kind', 20);
            // Trống = tài sản quay về dùng tỷ lệ của chủ nhà.
            $table->decimal('percent', 5, 2)->nullable();
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['owner_id', 'kind', 'effective_from']);
            $table->index(['property_id', 'kind', 'effective_from']);
        });

        DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT commission_rules_one_target CHECK ((owner_id IS NULL) <> (property_id IS NULL))');
        DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT commission_rules_percent CHECK ((percent IS NOT NULL OR property_id IS NOT NULL) AND (percent IS NULL OR (percent >= 0 AND percent <= 100)))');

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('documentable_type', 50);
            $table->unsignedBigInteger('documentable_id');
            $table->string('kind', 20);
            $table->string('title');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->date('expires_at')->nullable()->index();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();

            $table->index(['documentable_type', 'documentable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('units');
        Schema::dropIfExists('properties');
    }
};
