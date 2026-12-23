<?php

use App\Enums\Role;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\StatementPrintController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $role = $request->user()?->role;

    return redirect($role === null || $role === Role::ChuNha ? '/chu-nha' : '/quan-tri');
});

Route::get('/giay-to/{document}', DocumentController::class)
    ->middleware(['auth', 'signed'])
    ->name('documents.show');

Route::get('/sao-ke/{statement}/in', StatementPrintController::class)
    ->middleware('auth')
    ->name('statements.print');

// Dùng ở trang báo 403: lối đăng xuất của từng cổng chỉ nhận đúng vai trò của cổng đó.
Route::post('/doi-tai-khoan', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect($request->input('cong') === 'quan-tri' ? '/quan-tri/login' : '/chu-nha/login');
})->name('switch-account');
