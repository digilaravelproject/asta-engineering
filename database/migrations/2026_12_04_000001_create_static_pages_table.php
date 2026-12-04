<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('static_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('content');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('static_pages')->insert([
            [
                'slug' => 'privacy_policy',
                'title' => 'Privacy Policy',
                'content' => 'Aastha Safe Link Engineering respects your privacy. We collect and use account, site, equipment, and inspection information only to provide inspection and safety engineering services, maintain records, generate reports, and communicate service updates. We do not sell personal information. Contact us if you need to review, correct, or delete your information.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'slug' => 'contact_us',
                'title' => 'Contact Us',
                'content' => "Aastha Safe Link Engineering\nShop-7, Umiya Kiran, Plot-71, Sector-21, Kamothe, Navi Mumbai\nPhone: 9920904473",
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('static_pages');
    }
};
