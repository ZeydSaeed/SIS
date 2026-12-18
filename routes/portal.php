<?php

use App\Http\Controllers\Portal\PortalAccessController;
use App\Http\Controllers\Portal\PortalCommitteeController;
use App\Http\Controllers\Portal\PortalHomeController;
use App\Http\Controllers\Portal\PortalLinksController;
use App\Http\Controllers\Portal\PortalTeacherAccountsController;
use App\Http\Controllers\Portal\PortalTeacherController;
use Illuminate\Support\Facades\Route;

/*
 * «البوابات الأكاديمية» (PD-038, 2026-12-18).
 *
 * Public portals, opened by the ID code alone: /p/{school code}/student and /p/{school code}/teacher. No staff sign-in;
 * PortalGate sets the link's school (RLS) and decides whether this browser has the portal open (session or remembered
 * device). The holder always comes from the opened portal, never from the address.
 */
Route::prefix('p/{school}')->where(['school' => '[A-Za-z0-9_-]{1,20}'])->group(function (): void {
    // DEC-088: `committee` = the exam committee's desk, opened with the member's own teacher code.
    foreach (['student', 'teacher', 'committee'] as $kind) {
        Route::prefix($kind)->name("portal.{$kind}.")->group(function () use ($kind): void {
            Route::get('/', [PortalAccessController::class, 'show'])->middleware("portal.gate:{$kind},guest")->name('sign-in');
            Route::post('/', [PortalAccessController::class, 'store'])->middleware(["portal.gate:{$kind},guest", 'throttle:60,1'])->name('open');
            Route::get('/home', [PortalHomeController::class, 'show'])->middleware("portal.gate:{$kind},holder")->name('home');
            Route::post('/logout', [PortalAccessController::class, 'destroy'])->middleware("portal.gate:{$kind},holder")->name('close');
        });
    }
    // «موادي» (DEC-086, part 4a): the teacher's marks and «إرسال للاعتماد» — the gradebook's handlers decide.
    Route::prefix('teacher')->name('portal.teacher.')->middleware(['portal.gate:teacher,holder', 'throttle:120,1'])->group(function (): void {
        Route::post('/marks', [PortalTeacherController::class, 'save'])->name('marks');
        Route::post('/submit', [PortalTeacherController::class, 'submit'])->name('submit');
    });
    // The committee desk (DEC-088): each action checks the member's role; the committee / gradebook handlers decide.
    Route::prefix('committee')->name('portal.committee.')->middleware(['portal.gate:committee,holder', 'throttle:60,1'])->group(function (): void {
        Route::post('/audit', [PortalCommitteeController::class, 'audit'])->name('audit');
        Route::post('/decide', [PortalCommitteeController::class, 'decide'])->name('decide');
        Route::post('/notice', [PortalCommitteeController::class, 'notice'])->name('notice');
        Route::post('/extend', [PortalCommitteeController::class, 'extend'])->name('extend');
    });
});

// The staff page of the school's portal links and their settings.
Route::middleware(['auth', 'verified', 'require.school.context'])->prefix('portals')->name('portals.')->group(function (): void {
    Route::get('/', [PortalLinksController::class, 'index'])->name('index');
    Route::put('/settings', [PortalLinksController::class, 'update'])->name('settings');
    // «تجهيز المدرسين للإدخال» (DEC-086): the coded teachers' internal accounts.
    Route::post('/teachers/prepare', [PortalTeacherAccountsController::class, 'prepare'])->name('teachers.prepare');
});
