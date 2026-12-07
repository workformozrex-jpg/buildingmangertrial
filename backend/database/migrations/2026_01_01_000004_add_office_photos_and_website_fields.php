<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office photos (shown on the public website) and the fields the website lists for each office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $t) {
            $t->unsignedSmallInteger('seats')->nullable()->after('super_area');
            $t->enum('space_type', ['private_office', 'cabin', 'coworking', 'meeting_room', 'floor'])->default('private_office')->after('seats');
            $t->text('description')->nullable()->after('amenities');
            $t->boolean('show_on_website')->default(true)->after('status');
        });

        Schema::create('office_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('office_id')->constrained()->cascadeOnDelete();
            $t->string('path', 500);                 // on the "public" disk
            $t->string('caption')->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0); // 0 = cover photo
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['office_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_photos');
        Schema::table('offices', function (Blueprint $t) {
            $t->dropColumn(['seats', 'space_type', 'description', 'show_on_website']);
        });
    }
};
