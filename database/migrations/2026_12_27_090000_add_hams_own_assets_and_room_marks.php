<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asset types and models that belong to one property only, which department looks after each asset type in a property,
 * and "This room has none": usual assets of a room type that a room does not have.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'models'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                // Empty means shared by every property.
                $table->unsignedInteger('hams_company_id')->nullable()->index();
            });
        }

        // Two properties may use the same code for their own types, so HamsCatalog::codeTaken() decides instead.
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['hams_code']);
            $table->index('hams_code');
        });

        Schema::create('hams_type_departments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id');
            $table->unsignedInteger('category_id');
            $table->unsignedInteger('department_id');
            $table->timestamps();
            $table->unique(['company_id', 'category_id']);
        });

        Schema::create('hams_room_none', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('room_id');
            $table->unsignedInteger('category_id');
            // Empty string instead of null, so the unique index also holds for types without an area.
            $table->string('area', 20)->default('');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('marked_by')->nullable();
            $table->string('marked_by_name');
            $table->timestamps();
            $table->unique(['room_id', 'category_id', 'area']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hams_room_none');
        Schema::dropIfExists('hams_type_departments');
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['hams_code']);
            $table->unique('hams_code');
        });
        foreach (['categories', 'models'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['hams_company_id']);
                $table->dropColumn('hams_company_id');
            });
        }
    }
};
