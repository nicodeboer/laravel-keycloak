<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $column = config('keycloak.users.identifier_column', 'keycloak_id');

        Schema::table('users', function (Blueprint $table) use ($column) {
            $table->string($column, 64)->nullable()->unique()->after('id');

            // Passwords live in Keycloak; local users created via JIT provisioning have none.
            if (Schema::hasColumn('users', 'password')) {
                $table->string('password')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        $column = config('keycloak.users.identifier_column', 'keycloak_id');

        Schema::table('users', function (Blueprint $table) use ($column) {
            $table->dropUnique([$column]);
            $table->dropColumn($column);
        });
    }
};
