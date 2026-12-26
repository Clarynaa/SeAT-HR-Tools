<?php

use Clarynaa\Hr\HrController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'locale'])->prefix('hr')->name('hr.')->group(function () {
    foreach (['diplomacy', 'recruitment'] as $section) {
        Route::get($section, [HrController::class, 'tickets'])->defaults('section', $section)->name($section);
        Route::post($section, [HrController::class, 'open'])->defaults('section', $section)->name("$section.open");
        Route::get("$section/{id}", [HrController::class, 'show'])->whereNumber('id')
            ->defaults('section', $section)->name("$section.show");
        Route::post("$section/{id}", [HrController::class, 'update'])->whereNumber('id')
            ->defaults('section', $section)->name("$section.update");
    }

    Route::get('blacklist', [HrController::class, 'entries'])->name('blacklist');
    Route::post('blacklist', [HrController::class, 'add'])->name('blacklist.add');
    Route::post('blacklist/settings', [HrController::class, 'saveSettings'])->name('blacklist.settings');
    Route::post('blacklist/remove', [HrController::class, 'remove'])->name('blacklist.remove');
});
