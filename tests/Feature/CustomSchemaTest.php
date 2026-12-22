<?php

namespace Ahinest\LaravelPermissionManager\Tests\Feature;

use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\RoleManagementService;
use Ahinest\LaravelPermissionManager\Services\UserPermissionManagementService;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\CustomRole;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Ahinest\LaravelPermissionManager\Tests\TestCase;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CustomSchemaTest extends TestCase
{
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);
        $app['config']->set('permission.models.role', CustomRole::class);
        foreach ($app['config']->get('permission.table_names') as $key => $value) {
            $app['config']->set('permission.table_names.'.$key, 'host_'.$value);
        }
        $app['config']->set('permission.column_names.role_pivot_key', 'host_role_id');
        $app['config']->set('permission.column_names.permission_pivot_key', 'host_permission_id');
        $app['config']->set('permission.column_names.model_morph_key', 'host_model_id');
    }

    public function test_timestamp_sort_uses_custom_names_and_preserves_ordinary_reads_when_disabled(): void
    {
        $actor = User::create(['name' => 'Reader']);
        $actor->assignRole(CustomRole::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
        Schema::table('host_roles', function ($table) {
            $table->renameColumn('created_at', 'created_on');
            $table->renameColumn('updated_at', 'changed_on');
        });
        $dated = new class extends CustomRole
        {
            public const CREATED_AT = 'created_on';

            public const UPDATED_AT = 'changed_on';
        };
        config(['permission.models.role' => $dated::class]);
        $queries = app(AuthorityQueryService::class);
        foreach (['created_at', 'updated_at'] as $sort) {
            $this->assertSame(1, $queries->roleMetadata($actor, sortBy: $sort)['total']);
        }
        $undated = new class extends CustomRole
        {
            public $timestamps = false;
        };
        config(['permission.models.role' => $undated::class]);
        $this->assertSame(1, $queries->roleMetadata($actor)['total']);
        $this->expectException(ValidationException::class);
        $queries->roleMetadata($actor, sortBy: 'created_at');
    }

    public function test_custom_role_tables_pivot_keys_and_morph_map_work(): void
    {
        Relation::enforceMorphMap(['host-user' => User::class]);
        try {
            $admin = User::create(['name' => 'Admin']);
            $admin->assignRole(CustomRole::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
            $target = User::create(['name' => 'Target']);
            $role = app(RoleManagementService::class)->create($admin, ['name' => 'ordinary', 'level' => 7]);
            app(UserPermissionManagementService::class)->replaceRoles($admin, $target, [$role->id]);
            $this->assertInstanceOf(CustomRole::class, $role);
            $this->assertFalse(Schema::hasTable('roles'));
            $this->assertDatabaseHas('host_model_has_roles', ['host_role_id' => $role->id, 'model_type' => 'host-user', 'host_model_id' => $target->id]);
            $queries = app(AuthorityQueryService::class);
            $this->assertSame($role->id, $queries->roleMetadata($admin, level: 7)['data'][0]['id']);
            $this->assertTrue($queries->roles($admin)->keyBy('id')[$role->id]['capabilities']['can_sync_permissions']);
        } finally {
            Relation::morphMap([], false);
            Relation::requireMorphMap(false);
        }
    }
}
