<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->string('email')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    if (! Schema::hasTable('roles')) {
        (require collect(glob(database_path('migrations/*create_permission_tables.php')))->first())->up();
    }
    Role::create(['name' => 'admin']);
    Role::create(['name' => 'moderator']);
    Role::create(['name' => 'clan_operator'])->givePermissionTo(Permission::findOrCreate('update_tracker::claim'));
    $this->person = function (?string $role = null): User {
        $user = (new User)->forceFill(['name' => $role ?? 'x', 'email' => uniqid() . '@example.org']);
        $user->saveQuietly();

        return $role ? $user->assignRole($role) : $user;
    };
});

it('asks for the right to change claims on every claim page', function () {
    $pages = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'tracker/admin'));

    expect($pages)->not->toBeEmpty();
    $pages->each(fn ($r) => expect($r->gatherMiddleware())->toContain('can:update_tracker::claim'));
    expect(($this->person)()->can('update_tracker::claim'))->toBeFalse()
        ->and(($this->person)('clan_operator')->can('update_tracker::claim'))->toBeTrue();
});

it('opens areas with access to roles and servers only for admins', function (string $resource) {
    $this->actingAs(($this->person)('moderator'));
    expect($resource::canAccess())->toBeFalse();
    $this->actingAs(($this->person)('admin'));
    expect($resource::canAccess())->toBeTrue();
})->with([
    App\Filament\Resources\NdaTemplateResource::class,
    App\Filament\Resources\NdaInvitationResource::class,
    App\Filament\Resources\RelayNodeResource::class,
]);
