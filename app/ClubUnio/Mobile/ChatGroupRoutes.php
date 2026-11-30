<?php

namespace App\ClubUnio\Mobile;

use Illuminate\Support\Facades\Route;

final class ChatGroupRoutes
{
    /** Register INSIDE the existing authenticated mobile clubs/{tenant} group. */
    public static function register(): void
    {
        Route::get('chat-groups', [ChatGroupController::class, 'options'])->name('chat-groups.options');
        Route::get('chat-groups/contacts', [ChatGroupController::class, 'contacts'])->name('chat-groups.contacts');
        Route::post('chat-groups', [ChatGroupController::class, 'create'])->name('chat-groups.create');
        Route::match(['GET', 'POST'], 'chat-groups/system-settings', [ChatGroupController::class, 'systemSettings'])
            ->name('chat-groups.system-settings');
        Route::get('chat-groups/{chat}', [ChatGroupController::class, 'show'])->whereNumber('chat')->name('chat-groups.show');
        Route::get('chat-groups/{chat}/image', [ChatGroupController::class, 'image'])->whereNumber('chat')->name('chat-groups.image');
        Route::post('chat-groups/{chat}/{action}', [ChatGroupController::class, 'command'])->whereNumber('chat')
            ->whereIn('action', ['update', 'add', 'remove', 'moderator', 'leave', 'archive'])->name('chat-groups.command');
    }
}
