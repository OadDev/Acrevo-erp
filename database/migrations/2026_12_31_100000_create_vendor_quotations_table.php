<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Supplier & Contractor Quotations: rates collected from material
     * suppliers, labour contractors and service providers (city visits,
     * builder expos, references...), kept in one place and comparable.
     *
     * Permissions: view / create / edit / delete, plus one per category
     * (material / labour / service) saying which categories a user can
     * see and work with. Admin gets all of them; anyone else is ticked on
     * the role/user screens.
     */
    public const PERMISSIONS = [
        'vendor_quotations.view', 'vendor_quotations.create', 'vendor_quotations.edit', 'vendor_quotations.delete',
        'vendor_quotations.material', 'vendor_quotations.labour', 'vendor_quotations.service',
    ];

    public function up(): void
    {
        Schema::create('vendor_quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quotation_no')->unique();
            $table->string('category', 20)->index();
            $table->string('vendor_name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('gst_number', 30)->nullable();
            $table->string('city', 100)->nullable()->index();
            $table->string('location')->nullable();
            $table->string('trade', 120)->nullable()->index();
            $table->string('item_name');
            $table->text('description')->nullable();
            $table->string('brand', 120)->nullable();
            $table->unsignedInteger('team_size')->nullable();
            $table->decimal('rate', 14, 2);
            $table->string('rate_unit', 20);
            $table->decimal('quantity', 14, 2)->nullable();
            $table->decimal('gst_percent', 5, 2)->nullable();
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->decimal('gst_amount', 16, 2)->default(0);
            $table->decimal('total_amount', 16, 2)->default(0);
            $table->text('inclusions')->nullable();
            $table->text('terms')->nullable();
            $table->date('quotation_date')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('source', 30)->nullable();
            $table->string('source_detail')->nullable();
            $table->string('status', 20)->default('received');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        Role::where('name', 'Admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_quotations');
        Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
