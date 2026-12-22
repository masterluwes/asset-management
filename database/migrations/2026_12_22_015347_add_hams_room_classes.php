<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TI2-183: each property's room classes (Standard, Executive, ...), what each class holds (models and quantities),
 * and the class of each room, so one registration can cover every room of a class.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hams_room_classes', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('company_id');
            $table->string('name', 50);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('hams_room_class_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('room_class_id');
            $table->unsignedInteger('model_id');
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
            $table->unique(['room_class_id', 'model_id']);
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedInteger('hams_room_class_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex(['hams_room_class_id']);
            $table->dropColumn('hams_room_class_id');
        });
        Schema::dropIfExists('hams_room_class_items');
        Schema::dropIfExists('hams_room_classes');
    }
};
