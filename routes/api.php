<?php

use App\Http\Controllers\Api\ApiV1Controller;
use Illuminate\Support\Facades\Route;

/*
| Personal-token API (/api/v1) for Home Assistant, Siri Shortcuts and voice assistants. Each route names the
| token ability it needs; the token owner's own permissions still apply (see AuthenticateApiToken).
*/

// Rate limited per token, not per IP, so one home network isn't throttled as a whole.
Route::middleware(['throttle:api-token'])->group(function () {
    Route::get('today', [ApiV1Controller::class, 'today'])->middleware('api.token:today:read');
    Route::post('lists/items', [ApiV1Controller::class, 'addListItem'])->middleware('api.token:lists:add');
    Route::post('pets/logs', [ApiV1Controller::class, 'logPet'])->middleware('api.token:pets:log');
    Route::post('notify', [ApiV1Controller::class, 'notify'])->middleware('api.token:notify:send');
});
