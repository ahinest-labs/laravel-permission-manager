<?php

namespace Ahinest\LaravelPermissionManager\Tests\Fixtures;

use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Models\Role;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/** Prepara cuentas, entradas explícitas y revocaciones en las dos bases de pruebas. */
final class TrashedAccounts
{
    public SoftDeletingUser $actor;

    public SoftDeletingUser $target;

    public Role $admin;

    public RecordingAuditStore $store;

    public function __construct()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('active')->default(true);
            $table->softDeletes(SoftDeletingUser::DELETED_AT);
        });
        Schema::create('test_sessions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('user_id');
        });
        config([
            'permission-manager.user_model' => SoftDeletingUser::class,
            'auth.providers.users.model' => SoftDeletingUser::class,
            'permission-manager.accounts' => ['manage_trashed' => true, 'detach_authority_on_delete' => true],
            'permission-manager.abilities' => [
                'users.trashed.view' => ['trash.view'],
                'users.restore' => ['trash.restore'],
                'users.force-delete' => ['trash.purge'],
            ],
            'permission-manager.transaction_tables' => ['test_sessions'],
            'permission-manager.audit.required' => false,
        ]);
        $this->store = new RecordingAuditStore;
        app()->instance(TransactionalAuditStore::class, $this->store);
        app()->instance(UserAccountWriter::class, new RevokingAccountWriter);
        $this->admin = Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]);
        $this->actor = SoftDeletingUser::create(['name' => 'Admin']);
        $this->actor->assignRole($this->admin);
        $this->admin->givePermissionTo(Permission::create(['name' => 'trash.view', 'guard_name' => 'web']));
        $this->admin->givePermissionTo(Permission::create(['name' => 'trash.restore', 'guard_name' => 'web']));
        $this->actor->givePermissionTo(Permission::create(['name' => 'trash.purge', 'guard_name' => 'web']));
        $this->target = SoftDeletingUser::create(['name' => 'Private target']);
        $this->target->delete();
        DB::table('test_sessions')->insert(['user_id' => $this->target->id]);
    }

    /** Simula una relación comercial que impide eliminar la fila física. */
    public function restrictDeletion(): void
    {
        Schema::create('test_orders', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
        });
        DB::table('test_orders')->insert(['user_id' => $this->target->id]);
    }
}
