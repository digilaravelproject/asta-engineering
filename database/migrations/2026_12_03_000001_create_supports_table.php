<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supports', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('email')->nullable();
            $table->string('phone_number', 20);
            $table->string('whatsapp_number', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('working_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('supports')->insert([
            'title' => 'Aastha Safe Link Engineering Support',
            'description' => 'Contact our support team for inspection, equipment, report, or account assistance.',
            'email' => null,
            'phone_number' => '9920904473',
            'whatsapp_number' => '9920904473',
            'address' => 'Shop 7, Umiya Kiran, Plot 71, Sector 21, Kamothe, Navi Mumbai',
            'working_hours' => 'Monday to Saturday, 9:00 AM to 6:00 PM',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('supports');
    }
};
