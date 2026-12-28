<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Terraria\AddedController;
use Terraria\OverviewController;
use Terraria\PlayersController;
use Terraria\SettingsController;
use Terraria\VersionController;
use Terraria\WorldsController;

// /api/client/servers/{server}/extensions/terraria. The panel lets every person of a server through: each action checks its own rights.
// The word behind each limit gives it a counter of its own. Without it the panel counts everything a person does in one, and looking would use up changing.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/overview', [OverviewController::class, 'overview']);
Route::get('/online', [OverviewController::class, 'online'])->middleware('throttle:40,1,terraria-online');
Route::get('/acts', [OverviewController::class, 'acts']);
Route::post('/acts', [OverviewController::class, 'act'])->middleware('throttle:40,1,terraria-act');
Route::post('/say', [OverviewController::class, 'say'])->middleware('throttle:20,1,terraria-say');
Route::post('/plan', [OverviewController::class, 'plan'])->middleware('throttle:20,1,terraria-plan');
Route::put('/count', [OverviewController::class, 'count'])->middleware('throttle:20,1,terraria-plan');
Route::delete('/plan', [OverviewController::class, 'calm']);

Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/settings/sheet', [SettingsController::class, 'show']);
Route::put('/settings/sheet', [SettingsController::class, 'save'])->middleware('throttle:30,1,terraria-settings');
Route::post('/settings/undo', [SettingsController::class, 'undo'])->middleware('throttle:30,1,terraria-settings');

Route::get('/players', [PlayersController::class, 'index']);
Route::post('/players/kick', [PlayersController::class, 'kick'])->middleware('throttle:30,1,terraria-players');
Route::post('/players/ban', [PlayersController::class, 'ban'])->middleware('throttle:30,1,terraria-players');
Route::post('/bans', [PlayersController::class, 'banName'])->middleware('throttle:30,1,terraria-players');
Route::delete('/bans/{ban}', [PlayersController::class, 'pardon'])->where('ban', '[0-9a-f]{1,16}');
Route::put('/whitelist', [PlayersController::class, 'whitelist'])->middleware('throttle:20,1,terraria-whitelist');
Route::get('/accounts', [PlayersController::class, 'accounts']);
Route::middleware('throttle:40,1,terraria-accounts')->group(function (): void {
    Route::post('/accounts', [PlayersController::class, 'account']);
    Route::post('/accounts/delete', [PlayersController::class, 'dropAccount']);
    Route::post('/groups', [PlayersController::class, 'group']);
    Route::post('/groups/delete', [PlayersController::class, 'dropGroup']);
    Route::put('/groups/right', [PlayersController::class, 'right']);
});

Route::get('/worlds', [WorldsController::class, 'index']);
Route::get('/worlds/link', [WorldsController::class, 'link'])->middleware('throttle:20,1,terraria-link');
Route::middleware('throttle:30,1,terraria-worlds')->group(function (): void {
    Route::post('/worlds', [WorldsController::class, 'create']);
    Route::post('/worlds/choose', [WorldsController::class, 'choose']);
    Route::post('/worlds/keep', [WorldsController::class, 'keep']);
    Route::post('/worlds/double', [WorldsController::class, 'double']);
    Route::post('/worlds/away', [WorldsController::class, 'away']);
    Route::post('/worlds/repair', [WorldsController::class, 'repair']);
    Route::post('/worlds/upload', [WorldsController::class, 'upload']);
    Route::post('/worlds/take', [WorldsController::class, 'take']);
    Route::post('/copies/{copy}', [WorldsController::class, 'back'])->where('copy', '[0-9a-f\-]{1,30}');
    Route::delete('/copies/{copy}', [WorldsController::class, 'forget'])->where('copy', '[0-9a-f\-]{1,30}');
});

Route::get('/added', [AddedController::class, 'index']);
Route::middleware('throttle:40,1,terraria-mods')->group(function (): void {
    Route::put('/added', [AddedController::class, 'turn']);
    Route::post('/added/upload', [AddedController::class, 'upload']);
    Route::post('/added/take', [AddedController::class, 'take']);
    Route::post('/added/drop', [AddedController::class, 'drop']);
});

Route::get('/version', [VersionController::class, 'index']);
Route::get('/version/now', [VersionController::class, 'now']);
Route::post('/version', [VersionController::class, 'change'])->middleware('throttle:10,1,terraria-version');
Route::post('/version/back', [VersionController::class, 'back'])->middleware('throttle:10,1,terraria-version');
