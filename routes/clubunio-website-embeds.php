<?php

use App\ClubUnio\Http\WebsiteEmbedController;
use Illuminate\Support\Facades\Route;

Route::get('v1/website-embeds/{embed}/{locale?}', WebsiteEmbedController::class)
    ->where(['embed' => '[a-f0-9]{32}', 'locale' => 'de|en'])
    ->middleware('throttle:60,1')
    ->name('clubunio.website.embed');
