<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\Payroll\EmployeeDirectoryController;
use App\Http\Controllers\Payroll\EmployeeLinkController;
use App\Http\Controllers\Payroll\ReceiptController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return $request->user()
        ? to_route('dashboard')
        : to_route('login');
})->name('home');

Route::get('verificar-documento/{issuance}', [ReceiptController::class, 'verifyDocument'])
    ->whereUuid('issuance')
    ->name('payroll.documents.verify');
Route::get('verificar-documento/{issuance}/qr', [ReceiptController::class, 'verificationQr'])
    ->whereUuid('issuance')
    ->name('payroll.documents.verify-qr');

Route::middleware(['auth', 'verified', 'ensure-two-factor'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('rrhh/empleados', [EmployeeDirectoryController::class, 'index'])->name('payroll.employees.index');
    Route::get('rrhh/empleados/{employee}', [EmployeeDirectoryController::class, 'show'])
        ->whereNumber('employee')
        ->name('payroll.employees.show');

    Route::get('mis-recibos', [ReceiptController::class, 'index'])->name('payroll.receipts.index');
    Route::get('mis-ar-c', [ReceiptController::class, 'myArcCertificates'])->name('payroll.arc.own');
    Route::get('mis-ar-c/{certificate}', [ReceiptController::class, 'myArcCertificate'])
        ->whereNumber('certificate')
        ->name('payroll.arc.own.show');
    Route::get('mi-constancia', [ReceiptController::class, 'employmentCertificate'])->name('payroll.certificate');
    Route::post('mi-constancia/emitir', [ReceiptController::class, 'issueEmploymentCertificate'])
        ->name('payroll.certificate.issue-own');
    Route::get('mis-recibos/{receipt}', [ReceiptController::class, 'show'])
        ->whereNumber('receipt')
        ->name('payroll.receipts.show');
    Route::get('rrhh/empleados/{employee}/vinculo', [EmployeeLinkController::class, 'show'])
        ->whereNumber('employee')
        ->name('payroll.employees.link-details');
    Route::patch('rrhh/empleados/{employee}/vinculo', [EmployeeLinkController::class, 'update'])
        ->whereNumber('employee')
        ->name('payroll.employees.link');
    Route::get('rrhh/empleados/{employee}/recibos', [ReceiptController::class, 'employeeReceipts'])
        ->whereNumber('employee')
        ->name('payroll.employees.receipts');
    Route::get('rrhh/empleados/{employee}/constancia', [ReceiptController::class, 'employeeCertificate'])
        ->whereNumber('employee')
        ->name('payroll.employees.certificate');
    Route::post('rrhh/empleados/{employee}/constancia/emitir', [ReceiptController::class, 'issueEmployeeCertificate'])
        ->whereNumber('employee')
        ->name('payroll.employees.certificate.issue');
    Route::get('rrhh/empleados/{employee}/arc', [ReceiptController::class, 'arcCertificates'])
        ->whereNumber('employee')
        ->name('payroll.employees.arc');
    Route::get('rrhh/empleados/{employee}/arc/{certificate}', [ReceiptController::class, 'arcCertificate'])
        ->whereNumber('employee')
        ->whereNumber('certificate')
        ->name('payroll.employees.arc.show');
    Route::get('rrhh/recibos/{receipt}', [ReceiptController::class, 'showAny'])
        ->whereNumber('receipt')
        ->name('payroll.receipts.show-any');
    Route::post('rrhh/recibos/{receipt}/emitir', [ReceiptController::class, 'issueAny'])
        ->whereNumber('receipt')
        ->name('payroll.receipts.issue-any');

    Route::controller(HelpController::class)->prefix('help')->name('help.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{category}/{slug}', 'show')->name('show');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/system.php';
