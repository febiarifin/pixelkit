<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SitePageController;
use App\Http\Controllers\SiteSettingController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureRegistrationIsOpen;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/site-assets/{type}', [SiteSettingController::class, 'asset'])->whereIn('type', ['logo', 'favicon'])->name('site.asset');
Route::get('/p/{page:slug}', [SitePageController::class, 'show'])->middleware('auth.session')->name('pages.show');
Route::get('/p/{page:slug}/images/{index}/{item}/{column}/{file}', [SitePageController::class, 'file'])
    ->whereNumber(['index', 'item'])->whereUuid('file')->name('pages.image');
Route::get('/p/{page:slug}/downloads/{index}/{item}/{column}/{file}', [SitePageController::class, 'file'])
    ->whereNumber(['index', 'item'])->whereUuid('file')->name('pages.download');
Route::get('/page-covers/{page:slug}/{version}', [SitePageController::class, 'cover'])->middleware('auth.session')->name('pages.cover');
Route::get('/p/{page:slug}/{record}', [SitePageController::class, 'show'])->middleware('auth.session')->name('pages.detail');
Route::get('/p/{page:slug}/{prefix}/{record}', [SitePageController::class, 'show'])->middleware('auth.session')->name('pages.group-detail');

Route::middleware('guest')->controller(AuthController::class)->group(function (): void {
    Route::get('/login', 'login')->name('login');
    Route::post('/login', 'authenticate')->middleware('throttle:login')->name('login.store');

    Route::middleware(EnsureRegistrationIsOpen::class)->group(function (): void {
        Route::get('/register', 'register')->name('register');
        Route::post('/register', 'store')->middleware('throttle:6,1')->name('register.store');
    });
});

Route::middleware(['auth', 'auth.session'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/no-access', [DashboardController::class, 'noAccess'])->name('no-access');
    Route::get('/dashboard', DashboardController::class)->can('view-dashboard')->name('dashboard');
    Route::view('/profile', 'profile')->can('view-profile')->name('profile');
    Route::put('/profile/password', [ProfileController::class, 'update'])
        ->can('edit-profile')->middleware('throttle:6,1')->name('profile.password');

    Route::prefix('menu/{menu:slug}')->name('menu.')->scopeBindings()->controller(MenuItemController::class)->group(function (): void {
        Route::get('/', 'index')->can('view-menu', 'menu')->name('index');
        Route::get('/create', 'create')->can('create-menu', 'menu')->name('create');
        Route::post('/', 'store')->can('create-menu', 'menu')->name('store');
        Route::get('/{item}/files/{column}/{file}/preview', 'file')->whereUuid('file')->can('view-menu', ['menu', 'item'])->name('preview');
        Route::get('/{item}/files/{column}/{file?}', 'file')->whereUuid('file')->can('view-menu', ['menu', 'item'])->name('file');
        Route::get('/{item}/edit', 'edit')->can('edit-menu', ['menu', 'item'])->name('edit');
        Route::put('/{item}', 'update')->can('edit-menu', ['menu', 'item'])->name('update');
        Route::delete('/{item}', 'destroy')->can('delete-menu', ['menu', 'item'])->name('destroy');
    });

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::post('pages/preview', [SitePageController::class, 'preview'])->can('create-pages')->name('pages.preview');
        Route::get('page-previews/{token}', [SitePageController::class, 'inspection'])->whereUuid('token')->can('view-pages')->name('pages.inspection');
        Route::post('pages/{page}/duplicate', [SitePageController::class, 'duplicate'])->can('create-pages')->name('pages.duplicate');
        Route::get('pages/data/{menu}', [SitePageController::class, 'rows'])->can('view-menu', 'menu')->name('pages.rows');
        Route::put('pages/{page}/preview', [SitePageController::class, 'preview'])->can('edit-pages')->name('pages.preview-edit');
        Route::get('pages/{page}/preview', [SitePageController::class, 'draft'])->can('view-pages')->name('pages.draft');
        Route::resource('pages', SitePageController::class)->except('show')
            ->middlewareFor('index', 'can:view-pages')
            ->middlewareFor(['create', 'store'], 'can:create-pages')
            ->middlewareFor(['edit', 'update'], 'can:edit-pages')
            ->middlewareFor('destroy', 'can:delete-pages');

        Route::resource('users', UserController::class)->except('show')
            ->middlewareFor('index', 'can:view-users')
            ->middlewareFor(['create', 'store'], 'can:create-users')
            ->middlewareFor(['edit', 'update'], 'can:edit-users,user')
            ->middlewareFor('destroy', 'can:delete-users,user');

        Route::resource('roles', RoleController::class)->except('show')
            ->middlewareFor('index', 'can:view-roles')
            ->middlewareFor(['create', 'store'], 'can:create-roles')
            ->middlewareFor(['edit', 'update'], 'can:edit-roles,role')
            ->middlewareFor('destroy', 'can:delete-roles,role');

        Route::resource('menus', MenuController::class)->except('show')
            ->middlewareFor('index', 'can:view-menus')
            ->middlewareFor(['create', 'store'], 'can:create-menus')
            ->middlewareFor(['edit', 'update'], 'can:edit-menus,menu')
            ->middlewareFor('destroy', 'can:delete-menus,menu');

        Route::get('/settings', [SiteSettingController::class, 'edit'])->can('view-settings')->name('settings.edit');
        Route::put('/settings', [SiteSettingController::class, 'update'])->can('edit-settings')->name('settings.update');
    });
});
