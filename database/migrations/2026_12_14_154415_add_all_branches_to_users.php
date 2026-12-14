<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Branch access is chosen per user (one, several or all branches) instead of through a role permission. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('all_branches')->default(false);
        });

        // Existing users keep the access their role gave them.
        $permission = DB::table('permissions')->where('slug', 'branches.all_access');
        $roleIds = DB::table('permission_role')->whereIn('permission_id', (clone $permission)->select('id'))->pluck('role_id');
        DB::table('users')->whereIn('role_id', $roleIds)->update(['all_branches' => true]);
        $permission->delete();
    }

    public function down(): void
    {
        // The role permission is not restored.
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('all_branches');
        });
    }
};
