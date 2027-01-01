<?php

use Clarynaa\Hr\DiplomacyTags;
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

    Route::post('diplomacy/tags', [DiplomacyTags::class, 'save'])->name('diplomacy.tags.create');
    Route::post('diplomacy/tags/{tag}', [DiplomacyTags::class, 'save'])->whereNumber('tag')->name('diplomacy.tags.edit');
    Route::post('diplomacy/tags/{tag}/delete', [DiplomacyTags::class, 'delete'])->whereNumber('tag')->name('diplomacy.tags.delete');
    Route::post('diplomacy/{id}/tags', [DiplomacyTags::class, 'assign'])->whereNumber('id')->name('diplomacy.tags.assign');

    Route::get('blacklist', [HrController::class, 'entries'])->name('blacklist');
    Route::post('blacklist', [HrController::class, 'add'])->name('blacklist.add');
    Route::post('blacklist/settings', [HrController::class, 'saveSettings'])->name('blacklist.settings');
    Route::post('blacklist/remove', [HrController::class, 'remove'])->name('blacklist.remove');
});
