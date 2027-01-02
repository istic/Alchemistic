<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_service_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invitation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('service', 50);
            $table->string('resource_id', 100);
            $table->string('resource_label');
            $table->string('role', 100);
            $table->timestamps();

            $table->unique(['invitation_id', 'service', 'resource_id']);
            $table->unique(['user_id', 'service', 'resource_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_service_roles');
    }
};
