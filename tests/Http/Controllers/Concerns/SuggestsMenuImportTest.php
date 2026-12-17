<?php

declare(strict_types=1);

namespace Igniter\Cart\Tests\Http\Controllers\Concerns;

use Igniter\Cart\Http\Controllers\Concerns\SuggestsMenuImport;
use Igniter\Cart\Models\Category;
use Igniter\Cart\Models\Menu;
use Igniter\System\Classes\ExtensionManager;
use Igniter\User\Facades\AdminAuth;
use Igniter\User\Models\User;
use Mockery;

function menuImportSuggester(): object
{
    return new class
    {
        use SuggestsMenuImport;
    };
}

function mockImportExportExtension(bool $installed, bool $disabled = false): void
{
    $extensionManager = Mockery::mock(ExtensionManager::class);
    $extensionManager->shouldReceive('hasExtension')->with('igniterlabs.importexport')->andReturn($installed);
    $extensionManager->shouldReceive('isDisabled')->with('igniterlabs.importexport')->andReturn($disabled);
    app()->instance(ExtensionManager::class, $extensionManager);
}

function mockAdminUserPermission(string $permission, bool $allowed): void
{
    $user = Mockery::mock(User::class);
    $user->shouldReceive('hasPermission')->with($permission)->andReturn($allowed);
    AdminAuth::shouldReceive('getUser')->andReturn($user);
}

beforeEach(function(): void {
    Menu::query()->delete();
    Category::query()->delete();
});

it('suggests nothing when records exist', function(): void {
    Menu::factory()->create();

    expect(menuImportSuggester()->getMenuImportSuggestion(new Menu))->toBeNull();
});

it('links to the import page when the import/export extension is installed', function(): void {
    mockImportExportExtension(installed: true);
    mockAdminUserPermission('IgniterLabs.ImportExport.Manage', true);

    expect(menuImportSuggester()->getMenuImportSuggestion(new Category))->toBe([
        'message' => lang('igniter.cart::default.menus.text_import_suggestion'),
        'label' => lang('igniter.cart::default.menus.button_import_menu'),
        'url' => admin_url('igniterlabs/importexport/import_export'),
        'icon' => 'fa-file-import',
    ]);
});

it('suggests nothing when the user cannot import', function(): void {
    mockImportExportExtension(installed: true);
    mockAdminUserPermission('IgniterLabs.ImportExport.Manage', false);

    expect(menuImportSuggester()->getMenuImportSuggestion(new Menu))->toBeNull();
});

it('suggests installing the import/export extension when it is missing or disabled', function(bool $installed, bool $disabled): void {
    mockImportExportExtension($installed, $disabled);
    mockAdminUserPermission('Admin.Extensions', true);

    expect(menuImportSuggester()->getMenuImportSuggestion(new Menu))->toBe([
        'message' => lang('igniter.cart::default.menus.text_install_import_suggestion'),
        'label' => lang('igniter.cart::default.menus.button_go_to_extensions'),
        'url' => admin_url('extensions'),
        'icon' => 'fa-puzzle-piece',
    ]);
})->with([
    'not installed' => [false, false],
    'disabled' => [true, true],
]);

it('suggests nothing when the user cannot install extensions', function(): void {
    mockImportExportExtension(installed: false);
    mockAdminUserPermission('Admin.Extensions', false);

    expect(menuImportSuggester()->getMenuImportSuggestion(new Menu))->toBeNull();
});

it('suggests nothing when no admin user is signed in', function(): void {
    mockImportExportExtension(installed: false);
    AdminAuth::shouldReceive('getUser')->andReturnNull();

    expect(menuImportSuggester()->getMenuImportSuggestion(new Menu))->toBeNull();
});
