<?php

declare(strict_types=1);

namespace Igniter\Cart\Http\Controllers\Concerns;

use Igniter\System\Classes\ExtensionManager;
use Igniter\User\Facades\AdminAuth;
use Illuminate\Database\Eloquent\Model;

trait SuggestsMenuImport
{
    public const string IMPORT_EXPORT_EXTENSION = 'igniterlabs.importexport';

    public function getMenuImportSuggestion(Model $model): ?array
    {
        if ($model->newQuery()->exists()) {
            return null;
        }

        $user = AdminAuth::getUser();
        $extensionManager = resolve(ExtensionManager::class);

        if ($extensionManager->hasExtension(self::IMPORT_EXPORT_EXTENSION)
            && !$extensionManager->isDisabled(self::IMPORT_EXPORT_EXTENSION)
        ) {
            return $user?->hasPermission('IgniterLabs.ImportExport.Manage') ? [
                'message' => lang('igniter.cart::default.menus.text_import_suggestion'),
                'label' => lang('igniter.cart::default.menus.button_import_menu'),
                'url' => admin_url('igniterlabs/importexport/import_export'),
                'icon' => 'fa-file-import',
            ] : null;
        }

        return $user?->hasPermission('Admin.Extensions') ? [
            'message' => lang('igniter.cart::default.menus.text_install_import_suggestion'),
            'label' => lang('igniter.cart::default.menus.button_go_to_extensions'),
            'url' => admin_url('extensions'),
            'icon' => 'fa-puzzle-piece',
        ] : null;
    }
}
