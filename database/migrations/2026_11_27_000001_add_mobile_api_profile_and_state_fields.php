<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('enterprise_name')->nullable()->after('name');
            $table->string('employee_license_code', 100)->nullable()->unique()->after('enterprise_name');
        });

        Schema::table('staff', function (Blueprint $table): void {
            $table->string('certification')->nullable()->after('employee_id');
        });

        Schema::create('state', function (Blueprint $table): void {
            $table->id();
            $table->string('lgd_code', 10)->unique();
            $table->string('name')->unique();
            $table->string('local_name')->nullable();
            $table->char('type', 1)->index();
            $table->timestamps();
        });

        $now = now();
        DB::table('state')->insert(array_map(
            fn (array $state): array => [
                'lgd_code' => $state[0],
                'name' => $state[1],
                'local_name' => $state[2],
                'type' => $state[3],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                ['35', 'Andaman And Nicobar Islands', 'ANDAMAN AND NICOBAR ISLANDS', 'U'],
                ['28', 'Andhra Pradesh', 'ANDHRA PRADESH', 'S'],
                ['12', 'Arunachal Pradesh', 'ARUNACHAL PRADESH', 'S'],
                ['18', 'Assam', 'ASSAM', 'S'],
                ['10', 'Bihar', 'BIHAR', 'S'],
                ['4', 'Chandigarh', 'CHANDIGARH', 'U'],
                ['22', 'Chhattisgarh', 'छत्तीसगढ़', 'S'],
                ['7', 'Delhi', 'DELHI', 'U'],
                ['30', 'Goa', 'GOA', 'S'],
                ['24', 'Gujarat', 'GUJARAT', 'S'],
                ['6', 'Haryana', 'HARYANA', 'S'],
                ['2', 'Himachal Pradesh', 'HIMACHAL PRADESH', 'S'],
                ['1', 'Jammu And Kashmir', 'JAMMU AND KASHMIR', 'U'],
                ['20', 'Jharkhand', 'झारखंड', 'S'],
                ['29', 'Karnataka', 'ಕರ್ನಾಟಕ', 'S'],
                ['32', 'Kerala', 'KERALA', 'S'],
                ['37', 'Ladakh', 'Ladakh', 'U'],
                ['31', 'Lakshadweep', 'LAKSHADWEEP', 'U'],
                ['23', 'Madhya Pradesh', 'MADHYA PRADESH', 'S'],
                ['27', 'Maharashtra', 'महाराष्ट्र', 'S'],
                ['14', 'Manipur', 'MANIPUR', 'S'],
                ['17', 'Meghalaya', 'MEGHALAYA', 'S'],
                ['15', 'Mizoram', 'MIZORAM', 'S'],
                ['13', 'Nagaland', 'NAGALAND', 'S'],
                ['21', 'Odisha', 'ଓଡ଼ିଶା', 'S'],
                ['34', 'Puducherry', 'PUDUCHERRY', 'U'],
                ['3', 'Punjab', 'PUNJAB', 'S'],
                ['8', 'Rajasthan', 'RAJASTHAN', 'S'],
                ['11', 'Sikkim', 'SIKKIM', 'S'],
                ['33', 'Tamil Nadu', 'TAMIL NADU', 'S'],
                ['36', 'Telangana', 'తెలంగాణ', 'S'],
                ['38', 'The Dadra And Nagar Haveli And Daman And Diu', 'THE DADRA AND NAGAR HAVELI AND DAMAN AND DIU', 'U'],
                ['16', 'Tripura', 'ত্রিপুরা', 'S'],
                ['9', 'Uttar Pradesh', 'UTTAR PRADESH', 'S'],
                ['5', 'Uttarakhand', 'UTTARAKHAND', 'S'],
                ['19', 'West Bengal', 'WEST BENGAL', 'S'],
            ]
        ));

        Schema::table('sites', function (Blueprint $table): void {
            $table->foreignId('state_id')->nullable()->after('customer_id')->constrained('state')->restrictOnDelete();
            $table->text('full_address')->nullable()->after('site_name');
            $table->decimal('latitude', 10, 7)->nullable()->after('full_address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('state_id');
            $table->dropColumn(['full_address', 'latitude', 'longitude']);
        });
        Schema::dropIfExists('state');
        Schema::table('staff', fn (Blueprint $table) => $table->dropColumn('certification'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['employee_license_code']);
            $table->dropColumn(['enterprise_name', 'employee_license_code']);
        });
    }
};
